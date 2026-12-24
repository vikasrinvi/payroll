<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Http\Requests\Payroll\CalculatePayrollRunRequest;
use App\Models\PayrollEmployee;
use App\Models\SalaryAdjustment;
use App\Repositories\SalaryAdjustmentRepository;
use App\Repositories\PayrollRunRepository;
use App\Repositories\SettingRepository;
use App\Services\PayrollRunService;
use App\Services\PdfRenderer;
use App\Support\ActivityLogger;
use App\Support\Money;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PayrollRunController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondsWithTask;

    use RendersAjax;

    private PayrollRunRepository $payrollRuns;
    private PayrollRunService $payrollRunService;
    private \App\Repositories\PaysheetRepository $paysheets;

    private \App\Repositories\BackgroundTaskRepository $backgroundTaskRepository;
    private \App\Services\BackgroundTaskService $backgroundTaskService;
    private \App\Services\PayslipPrinter $payslipPrinter;
    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(PayrollRunRepository $payrollRuns, PayrollRunService $payrollRunService, \App\Repositories\PaysheetRepository $paysheets, \App\Repositories\BackgroundTaskRepository $backgroundTaskRepository, \App\Services\BackgroundTaskService $backgroundTaskService, \App\Services\PayslipPrinter $payslipPrinter, \App\Tables\TableRegistry $tableRegistry)
    {
        $this->backgroundTaskRepository = $backgroundTaskRepository;
        $this->backgroundTaskService = $backgroundTaskService;
        $this->payslipPrinter = $payslipPrinter;
        $this->tableRegistry = $tableRegistry;
        $this->paysheets = $paysheets;
        $this->payrollRuns = $payrollRuns;
        $this->payrollRunService = $payrollRunService;
    }

    public function index(Request $request)
    {
        $data = $this->sheetData($request);
        // Attendance, Salary Master, rules… changed since the month was calculated: it is calculated again
        // in the background (the register loads again when it is done).
        $task = $this->recalculateInBackground($request, $data['latestRunForMonth']);
        if ($task && $task->isFinished()) {
            $data = $this->sheetData($request); // already done (quick, or the "sync" queue)
        }
        $data['autoTask'] = $task && ! $task->isFinished() ? $task->toClient() : null;

        return $this->renderPage($request, 'payroll.index', $data);
    }

    /** Payroll run details: every employee's salary in it (eye button in Payroll Runs). */
    public function showRun(Request $request, \App\Models\PayrollRun $payrollRun)
    {
        // Calculated again first when something changed since (the view shows the salary as it is now).
        if ($request->user()->canAccess('payroll.calculate')) {
            $this->payrollRunService->refreshIfOutdated($payrollRun);
        }
        // "Paysheet details" ticked: a column for every head (off by default, like the payslip);
        // from / to: only that range of employee codes; category: only that employee category
        // (not sent = the default one, Office Staff; sent empty = all).
        return $this->renderPage($request, 'payroll.partials.run-view', $this->paysheets->forRun($payrollRun, $request->boolean('details'), $request->query('from'), $request->query('to'), $this->paysheetCategory($request), $request->query()) + [
            'bankFile' => \App\Support\BankTransferFile::build($payrollRun),
            'ecrFile' => \App\Support\PfEcrFile::build($payrollRun),
        ]);
    }

    /** The paysheet's one Employee Category: the default when not sent, '' (all) when sent empty. */
    private function paysheetCategory(Request $request): string
    {
        return $request->query->has('category')
            ? (string) $request->query('category')
            : (string) \App\Support\CategoryFilter::defaultKey();
    }

    /**
     * Download → CSV / PDF of a run's paysheet with the columns chosen on the page (cols=sl,employee,…);
     * the PDF looks like its Print, the CSV has one column per heading plus the title rows on top.
     */
    public function downloadRun(Request $request, \App\Models\PayrollRun $payrollRun)
    {
        // PDF and CSV are both made in the background; the page downloads the file when it is ready.
        $pdf = $request->query('format') === 'pdf';
        // Excel (as on screen) and CSV (one value per column) are both made by the CSV job.
        $format = in_array($request->query('format'), ['xlsx', 'xlsx_flat', 'csv'], true) ? $request->query('format') : 'csv';
        $monthName = Carbon::createFromFormat('Y-m', $payrollRun->period->period_key)->format('M Y');
        $task = $this->backgroundTaskService->start($request->user(),
            $pdf ? \App\Models\BackgroundTask::TYPE_PAYSHEET_PDF : \App\Models\BackgroundTask::TYPE_PAYSHEET_CSV,
            __($pdf ? 'messages.tasks.label_paysheet' : 'messages.tasks.label_paysheet_' . ($format === 'csv' ? 'csv' : 'xlsx'), ['month' => $monthName]),
            $pdf ? \App\Jobs\PaysheetPdfJob::class : \App\Jobs\PaysheetCsvJob::class, [
                'run_id' => $payrollRun->id,
                'details' => $request->boolean('details'),
                'format' => $format,
                'from' => $request->query('from'),
                'to' => $request->query('to'),
                'category' => $this->paysheetCategory($request),
                // The Filters form (bank, PF, ESIC…), as on screen.
                'filters' => \App\Support\PaysheetFilters::used(\App\Support\PaysheetFilters::fromInput($request->query())),
                'paper' => $request->query('paper'),
                'orientation' => $request->query('orientation'),
                'cols' => $request->query('cols'),
                // Single lines hidden in Columns: "rates:1,employee:0".
                'hide' => mb_substr((string) $request->query('hide', ''), 0, 500),
                // Order sorted on screen by a heading: "net:0:desc" (column : line : direction).
                'sort' => mb_substr((string) $request->query('sort', ''), 0, 60),
            ]);

        return $this->taskResponse($request, $task);
    }

    /**
     * Bank transfer file of a run for the bank's bulk NEFT upload (Download → Bank transfer file):
     * Excel (.xlsx, account numbers kept as text) by default, or CSV with ?format=csv.
     */
    public function bankFile(Request $request, \App\Models\PayrollRun $payrollRun)
    {
        $file = \App\Support\BankTransferFile::build($payrollRun);
        $month = $payrollRun->period->period_key;
        $name = 'Bank-Transfer-' . $month . '-run-' . $payrollRun->id;
        $excel = $request->query('format') !== 'csv' && \App\Support\SimpleXlsx::available();
        app(ActivityLogger::class)->log('payroll', 'report_export', 'Bank transfer file ' . $month . ($excel ? ' (xlsx)' : ' (csv)'), ['run' => $payrollRun->id, 'employees' => count($file['rows'])]);
        $rows = array_merge([\App\Support\BankTransferFile::HEADINGS], $file['rows']);

        if ($excel) {
            return response()->download(\App\Support\SimpleXlsx::write($rows, 'Salary ' . $month), $name . '.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($out, \App\Support\CsvCell::row(array_map(function ($value) {
                    return is_float($value) ? number_format($value, 2, '.', '') : $value;
                }, $row)));
            }
            fclose($out);
        }, $name . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** EPFO ECR 2.0 text file of a run (Download → PF ECR file), uploaded on the EPFO portal. */
    public function ecrFile(\App\Models\PayrollRun $payrollRun)
    {
        $file = \App\Support\PfEcrFile::build($payrollRun);
        $month = $payrollRun->period->period_key;
        app(ActivityLogger::class)->log('payroll', 'report_export', 'PF ECR file ' . $month, ['run' => $payrollRun->id, 'members' => count($file['lines'])]);

        return response()->streamDownload(function () use ($file) {
            echo implode("\n", $file['lines']);
        }, 'ECR-' . $month . '-run-' . $payrollRun->id . '.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Salary rows of a run in Sr. No. order (employees without one last, by code). */

    /** Calculate Payroll runs in the background; the page is told when it starts and when it is done. */
    public function calculate(CalculatePayrollRunRequest $request)
    {
        $this->assertEarlierMonthsTransferred($request->validated()['period_month']);

        return $this->startTask($request, \App\Models\BackgroundTask::TYPE_PAYROLL_CALCULATE, \App\Jobs\CalculatePayrollJob::class, 'messages.tasks.label_calculate');
    }

    /** Transfer All runs in the background too. */
    public function releaseAll(CalculatePayrollRunRequest $request)
    {
        $this->assertEarlierMonthsTransferred($request->validated()['period_month']);

        return $this->startTask($request, \App\Models\BackgroundTask::TYPE_PAYROLL_RELEASE_ALL, \App\Jobs\ReleaseAllPayrollJob::class, 'messages.tasks.label_release_all');
    }

    /** Next month's salary waits until the months before are transferred (the register shows it as a popup first). */
    private function assertEarlierMonthsTransferred(string $month): void
    {
        $pending = $this->payrollRuns->earlierMonthNotTransferred($month);
        if ($pending) {
            throw \Illuminate\Validation\ValidationException::withMessages(['period_month' => __('messages.payroll.previous_month_pending', [
                'previous' => $pending['label'],
                'count' => $pending['count'],
                'month' => Carbon::createFromFormat('Y-m', $month)->format('F Y'),
            ])]);
        }
    }

    private function startTask(CalculatePayrollRunRequest $request, string $type, string $jobClass, string $labelKey)
    {
        $month = $request->validated()['period_month'];
        $label = __($labelKey, ['month' => Carbon::createFromFormat('Y-m', $month)->format('M Y')]);
        $task = $this->backgroundTaskService->start($request->user(), $type, $label, $jobClass, [
            'month' => $month,
            // When it is done, the Salary Register of that month is loaded again.
            'refresh' => route('payroll.index', ['month' => $month]),
        ]);
        // Quick enough to be done already (or the "sync" queue): say what it did.
        $message = $task->isFinished() ? $task->message : __('messages.tasks.started', ['label' => $label]);
        if ($task->status === \App\Models\BackgroundTask::FAILED) {
            throw \Illuminate\Validation\ValidationException::withMessages(['period_month' => $task->message]);
        }

        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'task' => $task->toClient(),
                'html' => view('payroll.index', $this->sheetData($request))->render(),
            ]);
        }

        return redirect()->route('payroll.index', ['month' => $month])->with('status', $message);
    }

    /** Starts Calculate Payroll of an outdated month (once; one already running is followed instead). */
    private function recalculateInBackground(Request $request, ?\App\Models\PayrollRun $run): ?\App\Models\BackgroundTask
    {
        if (! $request->user()->canAccess('payroll.calculate') || ! $this->payrollRunService->isOutdated($run)) {
            return null;
        }
        $month = $run->period->period_key;
        $running = $this->backgroundTaskRepository->runningForMonth(\App\Models\BackgroundTask::TYPE_PAYROLL_CALCULATE, $month);
        if ($running) {
            return $running->user_id === $request->user()->id ? $running : null;
        }
        $task = $this->backgroundTaskService->start($request->user(), \App\Models\BackgroundTask::TYPE_PAYROLL_CALCULATE,
            __('messages.tasks.label_recalculate', ['month' => Carbon::createFromFormat('Y-m', $month)->format('M Y')]), \App\Jobs\CalculatePayrollJob::class, [
                'month' => $month,
                'only_existing' => true,
                'refresh' => route('payroll.index', ['month' => $month]),
            ]);

        return $task;
    }

    public function settleEmployee(Request $request, PayrollEmployee $payrollEmployee)
    {
        $this->assertEarlierMonthsTransferred($payrollEmployee->run->period->period_key);
        $row = $this->payrollRunService->releaseEmployee($payrollEmployee);
        $this->rememberMonth($request, $row);
        app(ActivityLogger::class)->log('payroll', 'transferred', null, ['net_pay' => Money::format($row->net_pay)], $row);

        return $this->registerResponse($request, __('messages.payroll.transferred_one', ['name' => optional($row->employee)->name]));
    }

    /**
     * Untransfer, step 1: the user's own email and password are checked again. On success the next step is
     * allowed for this salary for 5 minutes (once). A wrong try is logged too.
     */
    public function verifyUntransfer(Request $request, PayrollEmployee $payrollEmployee)
    {
        $this->checkOwnLogin($request, $payrollEmployee);
        $request->session()->put('untransfer_verified.' . $payrollEmployee->id, now()->timestamp);

        return response()->json(['message' => __('messages.payroll.untransfer_verified')]);
    }

    /** Untransfer All, step 1: the same login check, for the whole month (valid 5 minutes, once). */
    public function verifyUntransferAll(Request $request)
    {
        $month = $this->untransferMonth($request);
        $this->checkOwnLogin($request);
        $request->session()->put('untransfer_verified.all.' . $month, now()->timestamp);

        return response()->json(['message' => __('messages.payroll.untransfer_verified')]);
    }

    /** Untransfer All, step 2 (after the confirm popup): every transferred salary of the month, each once. */
    public function untransferAll(Request $request)
    {
        $month = $this->untransferMonth($request);
        $verifiedAt = (int) $request->session()->pull('untransfer_verified.all.' . $month, 0);
        if ($verifiedAt < now()->subMinutes(5)->timestamp) {
            throw \Illuminate\Validation\ValidationException::withMessages(['salary' => __('messages.payroll.untransfer_verify_first')]);
        }
        // Done in the background (like Transfer All): the register reloads when it is finished.
        $label = __('messages.tasks.label_untransfer_all', ['month' => Carbon::createFromFormat('Y-m', $month)->format('M Y')]);
        $task = $this->backgroundTaskService->start($request->user(), \App\Models\BackgroundTask::TYPE_PAYROLL_UNTRANSFER_ALL, $label,
            \App\Jobs\UntransferAllPayrollJob::class, ['month' => $month, 'refresh' => route('payroll.index', ['month' => $month])]);
        if ($task->status === \App\Models\BackgroundTask::FAILED) {
            throw \Illuminate\Validation\ValidationException::withMessages(['salary' => $task->message]);
        }

        return response()->json([
            'message' => $task->isFinished() ? $task->message : __('messages.tasks.started', ['label' => $label]),
            'task' => $task->toClient(),
        ]);
    }

    private function untransferMonth(Request $request): string
    {
        return $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
    }

    /** The user's own email + password, checked again (a wrong try is logged). */
    private function checkOwnLogin(Request $request, ?PayrollEmployee $row = null): void
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:190'],
        ]);
        $user = $request->user();
        if (strcasecmp(trim($data['email']), (string) $user->email) !== 0 || ! \Illuminate\Support\Facades\Hash::check($data['password'], $user->password)) {
            app(ActivityLogger::class)->log('payroll', 'untransfer_denied', $row ? null : 'Untransfer All ' . $request->input('month'), ['reason' => 'wrong email or password'], $row);
            throw \Illuminate\Validation\ValidationException::withMessages(['password' => __('messages.payroll.untransfer_wrong_login')]);
        }
    }

    /** Untransfer, step 2 (after the confirm popup): back to not transferred, once; nothing else changes. */
    public function untransfer(Request $request, PayrollEmployee $payrollEmployee)
    {
        $verifiedAt = (int) $request->session()->pull('untransfer_verified.' . $payrollEmployee->id, 0);
        if ($verifiedAt < now()->subMinutes(5)->timestamp) {
            throw \Illuminate\Validation\ValidationException::withMessages(['salary' => __('messages.payroll.untransfer_verify_first')]);
        }
        $transferredAt = optional($payrollEmployee->settled_at)->format('d M Y, h:i A');
        $row = $this->payrollRunService->untransfer($payrollEmployee);
        $this->rememberMonth($request, $row);
        app(ActivityLogger::class)->log('payroll', 'untransferred', null, [
            'net_pay' => Money::format($row->net_pay),
            'transferred_on' => $transferredAt,
            'password_checked' => true,
        ], $row);

        return $this->registerResponse($request, __('messages.payroll.untransferred_one', ['name' => optional($row->employee)->name]));
    }

    /** Generates the salary of just this employee for the month. */
    public function generateEmployee(CalculatePayrollRunRequest $request, \App\Models\Employee $employee)
    {
        $this->assertEarlierMonthsTransferred($request->validated()['period_month']);
        $row = $this->payrollRunService->generateEmployee($employee, $request->validated()['period_month']);
        $this->rememberMonth($request, $row);
        app(ActivityLogger::class)->log('payroll', 'generated', null, ['net_pay' => Money::format($row->net_pay)], $row);

        return $this->registerResponse($request, __('messages.payroll.generated_one', ['name' => $employee->name, 'net' => Money::format($row->net_pay)]));
    }

    public function recalculateEmployee(Request $request, PayrollEmployee $payrollEmployee)
    {
        $row = $this->payrollRunService->recalculateEmployee($payrollEmployee);
        $this->rememberMonth($request, $row);
        app(ActivityLogger::class)->log('payroll', 'recalculated', null, ['net_pay' => Money::format($row->net_pay)], $row);

        return $this->registerResponse($request, __('messages.payroll.recalculated', ['name' => optional($row->employee)->name]));
    }

    public function adjustEmployee(Request $request, PayrollEmployee $payrollEmployee)
    {
        $data = $request->validate([
            'extra_earning' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'extra_earning_note' => ['nullable', 'string', 'max:150'],
            'extra_deduction' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'extra_deduction_note' => ['nullable', 'string', 'max:150'],
        ], [
            'extra_earning.min' => __('messages.payroll.earning_negative'),
            'extra_deduction.min' => __('messages.payroll.deduction_negative'),
        ]);

        $row = $this->payrollRunService->saveAdjustments($payrollEmployee, $data);
        $this->rememberMonth($request, $row);
        app(ActivityLogger::class)->log('payroll', 'adjusted', null, [
            'extra_earning' => Money::format((float) ($data['extra_earning'] ?? 0)) . (!empty($data['extra_earning_note']) ? ' (' . $data['extra_earning_note'] . ')' : ''),
            'extra_deduction' => Money::format((float) ($data['extra_deduction'] ?? 0)) . (!empty($data['extra_deduction_note']) ? ' (' . $data['extra_deduction_note'] . ')' : ''),
            'net_pay' => Money::format($row->net_pay),
        ], $row);

        return $this->registerResponse($request, __('messages.payroll.adjusted', ['name' => optional($row->employee)->name, 'amount' => Money::format($row->net_pay)]));
    }

    /** Transferred salary: what it should have been now, and the difference still to settle (JSON for the form). */
    public function correctionDifference(PayrollEmployee $payrollEmployee, SalaryAdjustmentRepository $adjustments)
    {
        return response()->json($adjustments->difference($payrollEmployee));
    }

    /** Paid too much / too little: settle the difference in a later month's salary. */
    public function storeCorrection(Request $request, PayrollEmployee $payrollEmployee, SalaryAdjustmentRepository $adjustments)
    {
        $data = $request->validate([
            'adjustment_type' => ['required', 'in:extra,recover'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'apply_month' => ['required', 'date_format:Y-m'],
            'reason' => ['required', 'string', 'max:150'],
        ]);

        $adjustment = $adjustments->create($payrollEmployee, $data);
        $this->rememberMonth($request, $payrollEmployee->fresh(['run.period']));

        return $this->registerResponse($request, __($adjustment->amount >= 0 ? 'messages.salary_adjustment.saved_extra' : 'messages.salary_adjustment.saved_recover', [
            'amount' => Money::format(abs($adjustment->amount)),
            'name' => optional($payrollEmployee->employee)->name,
            'month' => SalaryAdjustment::monthLabel($adjustment->apply_month),
        ]));
    }

    public function destroyCorrection(Request $request, SalaryAdjustment $salaryAdjustment, SalaryAdjustmentRepository $adjustments)
    {
        $adjustments->delete($salaryAdjustment);

        return $this->registerResponse($request, __('messages.salary_adjustment.deleted'));
    }

    /** Month-level payroll action in the activity log. */
    private function rememberMonth(Request $request, PayrollEmployee $row): void
    {
        $request->merge(['month' => $request->input('month') ?: optional(optional($row->run)->period)->period_key]);
    }

    private function registerResponse(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('payroll.index', $this->sheetData($request))->render(),
            ]);
        }

        return redirect()->route('payroll.index', ['month' => $this->requestMonth($request)])->with('status', $message);
    }

    private function requestMonth(Request $request): string
    {
        return $request->input('period_month') ?: ($request->input('month') ?: Carbon::today()->subMonth()->format('Y-m'));
    }

    public function downloadPayslip(Request $request, PayrollEmployee $payrollEmployee)
    {
        $payrollEmployee->load(['employee.department', 'employee.company', 'run.period', 'items']);

        if ($payrollEmployee->status !== PayrollConstants::PAYROLL_PAID) {
            abort(403, __('messages.payroll.payslip_after_transfer'));
        }

        $user = $request->user();
        $isOwnPayslip = optional($user->employee)->id === $payrollEmployee->employee_id;

        if (! $isOwnPayslip && ! $user->canAccess('payroll.view')) {
            abort(403, __('messages.payroll.payslip_forbidden'));
        }

        $period = optional(optional($payrollEmployee->run)->period)->period_key ?: 'salary';
        $employeeCode = optional($payrollEmployee->employee)->employee_code ?: 'employee';
        $filename = preg_replace('/[^A-Za-z0-9_-]+/', '-', $employeeCode . '-Payslip-' . $period) . '.pdf';
        // Same sheet as Payroll → Payslips (default slips per sheet and paper).
        $pdfPath = $this->payslipPrinter->render(collect([$payrollEmployee]), \App\Services\PayslipPrinter::options([]), $employeeCode . '-' . $period);
        app(ActivityLogger::class)->log('payroll', 'payslip', null, [], $payrollEmployee);

        return response()->download($pdfPath, $filename, [
            'Content-Type' => 'application/pdf',
        ])->deleteFileAfterSend(true);
    }

    public const REGISTER_PAGE_SIZES = \App\Support\PerPage::OPTIONS;

    /**
     * One page of the register: generated salaries first, then employees still without one,
     * narrowed by search (name / code / Sr. No.), department, employee category and status.
     */
    private function registerPage(?Request $request, array $sheet): array
    {
        $filters = [
            'search' => trim((string) optional($request)->query('search', '')),
            'dept' => array_values(array_filter(array_map('intval', (array) optional($request)->query('dept', [])))),
            'state' => array_values(array_intersect((array) optional($request)->query('state', []), ['draft', 'transferred', 'not_generated'])),
            // Employee Category: opens with the default one (Office Staff).
            'cat' => \App\Support\CategoryFilter::picked($request),
            'per_page' => \App\Support\PerPage::resolve(optional($request)->query('per_page')),
        ];

        $generatedIds = $sheet['registerRows']->pluck('employee_id')->all();
        $entries = $sheet['registerRows']->concat(
            $sheet['eligibleEmployees']->reject(function ($employee) use ($generatedIds) {
                return in_array($employee->id, $generatedIds, true);
            })
        );

        $search = mb_strtolower($filters['search']);
        $entries = $entries->filter(function ($entry) use ($filters, $search) {
            $employee = $entry instanceof PayrollEmployee ? $entry->employee : $entry;
            if ($search !== '') {
                $text = mb_strtolower(implode(' ', [optional($employee)->name, optional($employee)->employee_code, optional($employee)->serial_no, optional($employee)->id]));
                if (mb_strpos($text, $search) === false) {
                    return false;
                }
            }
            if ($filters['dept'] && ! in_array((int) optional($employee)->department_id, $filters['dept'], true)) {
                return false;
            }
            if ($filters['cat'] && (! $employee || ! in_array(\App\Support\CategoryFilter::key($employee), $filters['cat'], true))) {
                return false;
            }
            if ($filters['state']) {
                $state = ! $entry instanceof PayrollEmployee ? 'not_generated'
                    : ($entry->status === PayrollConstants::PAYROLL_PAID ? 'transferred' : 'draft');

                return in_array($state, $filters['state'], true);
            }

            return true;
        })->values();

        $page = max(1, (int) optional($request)->query('page', 1));
        $lastPage = max(1, (int) ceil($entries->count() / $filters['per_page']));
        $page = min($page, $lastPage);
        $query = array_filter([
            'month' => optional($request)->query('month'),
            'search' => $filters['search'],
            'dept' => $filters['dept'],
            'state' => $filters['state'],
            'cat' => \App\Support\CategoryFilter::query($filters['cat']),
            'per_page' => $filters['per_page'] === \App\Support\PerPage::DEFAULT ? null : $filters['per_page'],
        ]);

        return [
            'registerPage' => new \Illuminate\Pagination\LengthAwarePaginator(
                $entries->forPage($page, $filters['per_page'])->values(),
                $entries->count(),
                $filters['per_page'],
                $page,
                ['path' => route('payroll.index'), 'query' => $query]
            ),
            'registerFilters' => $filters,
            'registerQuery' => $query + ($page > 1 ? ['page' => $page] : []),
            'departments' => $this->paysheets->departmentOptions(),
            'categoryOptions' => \App\Support\CategoryFilter::options(),
        ];
    }

    private function sheetData(?Request $request = null): array
    {
        $tableConfig = config('payroll.tables.payroll_runs');
        $tableConfig['columns'] = config('payroll_columns.' . $tableConfig['columns_key'], []);
        $selectedMonth = optional($request)->input('month')
            ?: (optional($request)->input('period_month') ?: Carbon::today()->subMonth()->format('Y-m'));
        $sheet = $this->payrollRuns->sheetData($selectedMonth);
        $page = $this->registerPage($request, $sheet);

        return $sheet + $page + [
            'previousPending' => $this->payrollRuns->earlierMonthNotTransferred($selectedMonth),
            'checklist' => $this->payrollRuns->readinessForCategories($sheet['readiness'], $page['registerFilters']['cat'], $sheet['registerRows'], $selectedMonth),
            'runsTable' => $this->tableRegistry->render('payroll_runs', $request),
            'tableConfig' => $tableConfig,
            'formFields' => config('payroll.forms.payroll_run'),
            'corrections' => app(SalaryAdjustmentRepository::class)->forMonth($selectedMonth),
        ];
    }
}