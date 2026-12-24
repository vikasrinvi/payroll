<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Models\EmployeeLoan;
use App\Repositories\EmployeeLoanRepository;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Loans & Advances page: give a loan / salary advance, its monthly EMI is cut from salary
 * from the start month until the balance is nil. Unreleased salaries are recalculated at once.
 * The work is done by App\Repositories\EmployeeLoanRepository.
 */
class EmployeeLoanController extends Controller
{
    use RendersAjax;

    private EmployeeLoanRepository $loans;

    public function __construct(EmployeeLoanRepository $loans)
    {
        $this->loans = $loans;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'payroll.loans', $this->pageData());
    }

    public function store(Request $request)
    {
        $this->loans->create($this->validated($request));

        return $this->saved($request, __('messages.loans.saved'));
    }

    public function update(Request $request, EmployeeLoan $loan)
    {
        $this->loans->update($loan, $this->validated($request));

        return $this->saved($request, __('messages.loans.updated'));
    }

    public function destroy(Request $request, EmployeeLoan $loan)
    {
        $this->loans->delete($loan);

        return $this->saved($request, __('messages.loans.deleted'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'loan_type' => ['required', Rule::in(array_keys(EmployeeLoan::TYPES))],
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'emi_amount' => ['required', 'numeric', 'min:1', 'lte:amount'],
            'start_month' => ['required', 'date_format:Y-m'],
            'given_on' => ['nullable', 'date'],
            'status' => ['required', Rule::in(array_keys(EmployeeLoan::statusOptions()))],
            'remarks' => ['nullable', 'string', 'max:255'],
        ], [
            'emi_amount.lte' => __('messages.loans.emi_too_big'),
        ], [
            'employee_id' => 'Employee',
            'emi_amount' => 'Monthly EMI',
            'start_month' => 'Recover from',
        ]);
        $data['status'] = (int) $data['status'];

        return $data;
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json([
                'message' => $message,
                'html' => view('payroll.loans', $this->pageData())->render(),
            ]);
        }

        return redirect()->route('loans.index')->with('status', $message);
    }

    private function pageData(): array
    {
        return $this->loans->pageData();
    }
}
