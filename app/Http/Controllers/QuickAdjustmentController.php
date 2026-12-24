<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Models\PayrollEmployee;
use App\Models\PayrollRun;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Salary Register → Quick Arrears & Deductions: every salary of the month in one sheet, with the
 * one-time Arrears / Incentive and Extra Deduction of each (the same as ✎ Adjust on one salary).
 * Changed rows are checked at once and saved together in the background.
 */
class QuickAdjustmentController extends Controller
{
    use RendersAjax;

    private \App\Repositories\PayrollRunRepository $payrollRunRepository;
    private \App\Services\BackgroundTaskService $backgroundTaskService;

    public function __construct(\App\Repositories\PayrollRunRepository $payrollRunRepository, \App\Services\BackgroundTaskService $backgroundTaskService)
    {
        $this->payrollRunRepository = $payrollRunRepository;
        $this->backgroundTaskService = $backgroundTaskService;
    }

    /** The boxes of a row (as in the Adjust form). */
    public const FIELDS = ['extra_earning', 'extra_earning_note', 'extra_deduction', 'extra_deduction_note'];

    public function index(Request $request)
    {
        return $this->renderPage($request, 'payroll.quick-adjust', $this->sheet($this->month($request)));
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            // Changed rows only, as one JSON field: {salary row id: {extra_earning, extra_earning_note, …}}
            'rows_json' => ['required', 'json'],
        ]);
        [$rows, $problems] = $this->checked($data['month'], (array) json_decode($data['rows_json'], true));
        if (! $rows && $problems) {
            throw ValidationException::withMessages(['rows_json' => implode(' ', array_slice($problems, 0, 10))]);
        }
        if (! $rows) {
            return $this->saved($request, $data['month'], __('messages.payroll.quick_adjust_nothing'));
        }

        $label = __('messages.tasks.label_quick_adjust', ['month' => Carbon::createFromFormat('Y-m', $data['month'])->format('M Y')]);
        $task = $this->backgroundTaskService->start($request->user(), \App\Models\BackgroundTask::TYPE_QUICK_ADJUST,
            $label, \App\Jobs\QuickAdjustmentSaveJob::class, [
                'month' => $data['month'],
                'rows' => $rows,
                // A wrong row stays on the page to be fixed: it is not loaded again.
                'refresh' => $problems ? null : route('payroll.quick-adjust', ['month' => $data['month']]),
            ]);
        if ($task->status === \App\Models\BackgroundTask::FAILED) {
            throw ValidationException::withMessages(['rows_json' => $task->message]);
        }
        if ($problems) {
            return response()->json([
                'message' => __('messages.employee.quick_some_refused', ['count' => count($problems), 'saved' => count($rows), 'errors' => implode(' ', array_slice($problems, 0, 10))]),
                'errors' => ['rows_json' => $problems],
                'some_refused' => true,
                'task' => $task->isFinished() ? null : $task->toClient(),
            ], 422);
        }
        if ($task->isFinished()) {
            return $this->saved($request, $data['month'], $task->message);
        }
        $message = __('messages.tasks.started', ['label' => $label]);
        if ($request->ajax()) {
            return response()->json(['message' => $message, 'task' => $task->toClient()]);
        }

        return redirect()->route('payroll.quick-adjust', ['month' => $data['month']])->with('status', $message);
    }

    /**
     * The rows as they will be saved, checked like the Adjust form: amounts 0 or more, short notes,
     * salaries of this month's run that are not transferred. Returns the right rows and what is wrong with the others.
     */
    private function checked(string $month, array $rows): array
    {
        $run = $this->run($month);
        $salaries = $run ? $this->payrollRuns()->salariesOfRun($run->id, array_values(array_filter(array_keys($rows), 'is_numeric')))->keyBy('id') : collect();
        $clean = [];
        $problems = [];
        foreach ($rows as $id => $values) {
            $salary = $salaries->get((int) $id);
            if (! $salary || ! is_array($values)) {
                continue;
            }
            $name = optional($salary->employee)->name . ' (' . optional($salary->employee)->employee_code . ')';
            if ($salary->keepsPaidAmounts()) {
                $problems[] = __($salary->isUntransferred() ? 'messages.payroll.untransferred_locked' : 'messages.payroll.locked', ['name' => $name]);
                continue;
            }
            $row = [];
            foreach (self::FIELDS as $field) {
                $value = trim((string) ($values[$field] ?? ''));
                if (in_array($field, ['extra_earning', 'extra_deduction'], true)) {
                    if ($value !== '' && (! is_numeric($value) || (float) $value < 0 || (float) $value > 9999999)) {
                        $problems[] = $name . ': ' . __($field === 'extra_earning' ? 'messages.payroll.earning_negative' : 'messages.payroll.deduction_negative');
                        continue 2;
                    }
                    $row[$field] = $value === '' ? 0 : round((float) $value, 2);
                } else {
                    if (mb_strlen($value) > 150) {
                        $problems[] = $name . ': ' . __('messages.payroll.quick_adjust_note_long');
                        continue 2;
                    }
                    $row[$field] = $value === '' ? null : $value;
                }
            }
            $clean[(int) $id] = $row;
        }

        return [$clean, $problems];
    }

    private function saved(Request $request, string $month, string $message)
    {
        if ($request->ajax()) {
            return response()->json(['message' => $message, 'html' => view('payroll.quick-adjust', $this->sheet($month))->render()]);
        }

        return redirect()->route('payroll.quick-adjust', ['month' => $month])->with('status', $message);
    }

    private function sheet(string $month): array
    {
        $run = $this->run($month);
        $rows = $run
            ? $this->payrollRuns()->salariesOfRun($run->id, null, ['employee.department', 'employee.category', 'items'])
                ->sortBy(function (PayrollEmployee $row) {
                    $employee = $row->employee;

                    return \App\Models\Employee::serialSortKey($employee);
                })->values()
            : collect();

        return [
            'selectedMonth' => $month,
            'monthLabel' => Carbon::createFromFormat('Y-m', $month)->format('F Y'),
            'run' => $run,
            'rows' => $rows->map(function (PayrollEmployee $row) {
                $manual = $row->items->filter(function ($item) {
                    return ! empty($item->meta['manual']);
                });
                $earning = $manual->firstWhere('component_type', 'earning');
                $deduction = $manual->firstWhere('component_type', 'deduction');

                return [
                    'salary' => $row,
                    'employee' => $row->employee,
                    'transferred' => $row->keepsPaidAmounts(),
                    'values' => [
                        'extra_earning' => $earning ? (float) $earning->amount : 0,
                        'extra_earning_note' => $earning ? (string) ($earning->meta['note'] ?? '') : '',
                        'extra_deduction' => $deduction ? (float) $deduction->amount : 0,
                        'extra_deduction_note' => $deduction ? (string) ($deduction->meta['note'] ?? '') : '',
                    ],
                ];
            }),
            'categories' => \App\Support\CategoryFilter::options(),
        ];
    }

    private function run(string $month): ?PayrollRun
    {
        return $this->payrollRuns()->latestRunOfMonth($month);
    }

    private function payrollRuns(): \App\Repositories\PayrollRunRepository
    {
        return $this->payrollRunRepository;
    }

    private function month(Request $request): string
    {
        $month = (string) $request->input('month');

        return preg_match('/^\d{4}-\d{2}$/', $month) ? $month : Carbon::today()->subMonthNoOverflow()->format('Y-m');
    }
}
