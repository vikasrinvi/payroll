<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Models\Employee;
use App\Repositories\FinalSettlementRepository;
use App\Repositories\SettingRepository;
use App\Services\FinalSettlementService;
use App\Services\PdfRenderer;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Full & Final page: employees who are separated or serving notice, and for each the
 * settlement (leave encashment, gratuity, notice recovery, loan balance…). Draft until
 * "Mark as Settled", which locks it and closes the employee's loans.
 */
class FinalSettlementController extends Controller
{
    use RendersAjax;

    private FinalSettlementService $settlements;
    private FinalSettlementRepository $records;

    public function __construct(FinalSettlementService $settlements, FinalSettlementRepository $records)
    {
        $this->settlements = $settlements;
        $this->records = $records;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'payroll.settlements', $this->listData());
    }

    public function show(Request $request, Employee $employee)
    {
        return $this->renderPage($request, 'payroll.settlement', $this->formData($employee));
    }

    public function save(Request $request, Employee $employee)
    {
        $this->settlements->save($employee, $this->validated($request));

        return $this->saved($request, $employee, __('messages.settlement.saved'));
    }

    public function settle(Request $request, Employee $employee)
    {
        $settlement = $this->settlements->forEmployee($employee);
        if (! $settlement) {
            throw ValidationException::withMessages(['settlement' => __('messages.settlement.save_first')]);
        }
        $this->settlements->settle($settlement);

        return $this->saved($request, $employee, __('messages.settlement.settled', ['name' => $employee->name]));
    }

    public function destroy(Request $request, Employee $employee)
    {
        $settlement = $this->settlements->forEmployee($employee);
        if ($settlement && $settlement->isSettled()) {
            throw ValidationException::withMessages(['settlement' => __('messages.settlement.already_settled')]);
        }
        optional($settlement)->delete();

        return $this->saved($request, $employee, __('messages.settlement.deleted'));
    }

    /** Settlement statement as PDF (to sign and hand over). */
    public function download(Employee $employee, PdfRenderer $pdf, SettingRepository $settings)
    {
        $settlement = $this->settlements->forEmployee($employee);
        abort_unless($settlement, 404);
        $settlement->load(['employee.department', 'settledBy']);
        $html = view('payroll.settlement-pdf', [
            'settlement' => $settlement,
            'company' => $settings->all()['app_name'] ?? config('app.name'),
            'logoUrl' => $pdf->logoDataUrl($settings->all()['logo_path'] ?? config('payroll.defaults.logo_path')),
        ])->render();
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '-', $employee->employee_code . '-Full-and-Final');
        $path = $pdf->render($html, $name, 30);
        app(ActivityLogger::class)->log('payroll', 'report_export', 'Full & Final statement ' . $employee->employee_code, ['settlement' => $settlement->id]);

        return response()->download($path, $name . '.pdf', ['Content-Type' => 'application/pdf'])->deleteFileAfterSend(true);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'leave_days' => ['required', 'numeric', 'min:0', 'max:999'],
            'notice_days_required' => ['required', 'integer', 'min:0', 'max:365'],
            'notice_days_served' => ['required', 'integer', 'min:0', 'max:365'],
            'gratuity_mode' => ['required', Rule::in(['auto', 'yes', 'no'])],
            'other_earnings' => ['nullable', 'numeric', 'min:0'],
            'other_earnings_note' => ['nullable', 'string', 'max:255'],
            'other_deductions' => ['nullable', 'numeric', 'min:0'],
            'other_deductions_note' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ], [], [
            'leave_days' => 'Leave days to encash',
            'notice_days_required' => 'Notice period',
            'notice_days_served' => 'Notice served',
        ]);
    }

    private function saved(Request $request, Employee $employee, string $message)
    {
        if ($request->ajax()) {
            return response()->json(['message' => $message, 'html' => view('payroll.settlement', $this->formData($employee))->render()]);
        }

        return redirect()->route('settlements.show', $employee)->with('status', $message);
    }

    private function listData(): array
    {
        return $this->records->listData();
    }

    private function formData(Employee $employee): array
    {
        $settlement = $this->settlements->forEmployee($employee);
        $inputs = $settlement ? $this->settlements->inputsOf($settlement) : $this->settlements->defaults($employee);
        $error = null;
        try {
            // A settled one shows what was settled; a draft shows its figures worked out again now.
            $figures = $settlement && $settlement->isSettled() ? $settlement->toArray() : $this->settlements->calculate($employee, $inputs);
        } catch (ValidationException $exception) {
            $figures = null;
            $error = collect($exception->errors())->flatten()->first();
        }

        return [
            'employee' => $employee->loadMissing('department'),
            'settlement' => $settlement,
            'inputs' => $inputs,
            'figures' => $figures,
            'error' => $error,
            'pendingSalaries' => $this->records->pendingSalaryMonths($employee),
        ];
    }
}
