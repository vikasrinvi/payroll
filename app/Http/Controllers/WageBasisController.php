<?php

namespace App\Http\Controllers;

use App\Models\WageBasis;
use App\Repositories\StatutoryPayrollRuleRepository;
use App\Support\PayrollConstants;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Wage basis master (Statutory Rules page): which salary parts a PF / ESIC rule is worked on.
 * Also added from the "+" next to the Wage Basis list in the Statutory Rule form.
 */
class WageBasisController extends Controller
{
    private StatutoryPayrollRuleRepository $statutoryRules;

    public function __construct(StatutoryPayrollRuleRepository $statutoryRules)
    {
        $this->statutoryRules = $statutoryRules;
    }

    public function store(Request $request)
    {
        $basis = $this->statutoryRules->createWageBasis($this->validated($request));

        // Added from the "+" in the Statutory Rule form: send back just the new option.
        if ($request->boolean('quick')) {
            return response()->json([
                'message' => __('messages.wage_basis.saved'),
                'option' => ['value' => (string) $basis->id, 'text' => $basis->name],
            ]);
        }

        return $this->saved($request, __('messages.wage_basis.saved'));
    }

    public function update(Request $request, WageBasis $wageBasis)
    {
        $this->statutoryRules->updateWageBasis($wageBasis, $this->validated($request, $wageBasis));

        return $this->saved($request, __('messages.wage_basis.updated'));
    }

    public function destroy(Request $request, WageBasis $wageBasis)
    {
        $this->statutoryRules->deleteWageBasis($wageBasis);

        return $this->saved($request, __('messages.wage_basis.deleted'));
    }

    private function validated(Request $request, ?WageBasis $wageBasis = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', new \App\Rules\FieldRule('slug_code'), Rule::unique('wage_bases', 'code')->ignore(optional($wageBasis)->id)],
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'parts' => ['required', 'array', 'min:1'],
            'parts.*' => [Rule::in(array_keys(WageBasis::partOptions()))],
        ], [
            'parts.required' => __('messages.wage_basis.parts_required'),
        ], ['parts' => 'Salary parts']);
        $data['parts'] = array_values(array_unique($data['parts']));
        $data['status'] = PayrollConstants::STATUS_ACTIVE;

        return $data;
    }

    /** Back to the Statutory Rules page (it lists the wage bases). */
    private function saved(Request $request, string $message)
    {
        return app(StatutoryPayrollRuleController::class)->respond($request, $message);
    }
}
