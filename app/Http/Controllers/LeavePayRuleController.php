<?php

namespace App\Http\Controllers;

use App\Models\LeavePayRule;
use App\Repositories\StatutoryPayrollRuleRepository;
use App\Support\PayrollConstants;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Leave pay rule master (Statutory Rules page): a paid leave day is paid at the chosen
 * salary parts ÷ day basis (e.g. Basic + DA ÷ 26). Dated, so older months keep their rule.
 */
class LeavePayRuleController extends Controller
{
    private StatutoryPayrollRuleRepository $statutoryRules;

    public function __construct(StatutoryPayrollRuleRepository $statutoryRules)
    {
        $this->statutoryRules = $statutoryRules;
    }

    public function store(Request $request)
    {
        $this->statutoryRules->createLeavePayRule($this->validated($request));

        return $this->saved($request, __('messages.leave_pay_rule.saved'));
    }

    public function update(Request $request, LeavePayRule $leavePayRule)
    {
        $this->statutoryRules->updateLeavePayRule($leavePayRule, $this->validated($request));

        return $this->saved($request, __('messages.leave_pay_rule.updated'));
    }

    public function destroy(Request $request, LeavePayRule $leavePayRule)
    {
        $this->statutoryRules->deleteLeavePayRule($leavePayRule);

        return $this->saved($request, __('messages.leave_pay_rule.deleted'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'day_basis' => ['required', 'integer', 'min:20', 'max:31'],
            'wage_basis_id' => ['required', 'integer', Rule::exists('wage_bases', 'id')],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ], [], [
            'day_basis' => 'Leave day = salary ÷',
            'wage_basis_id' => 'Paid on',
        ]);
        $data['effective_to'] = $data['effective_to'] ?? null;
        $data['status'] = PayrollConstants::STATUS_ACTIVE;
        // The repository ends the open rule before a new one and rejects overlapping dates.

        return $data;
    }

    private function saved(Request $request, string $message)
    {
        return app(StatutoryPayrollRuleController::class)->respond($request, $message);
    }
}
