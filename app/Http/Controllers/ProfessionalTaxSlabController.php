<?php

namespace App\Http\Controllers;

use App\Models\ProfessionalTaxSlab;
use App\Repositories\StatutoryPayrollRuleRepository;
use App\Support\PayrollConstants;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Professional Tax slab master (Statutory Rules page): per state, the monthly PT for an
 * earned-gross range. Dated, so a new rate from a later date keeps older months as they were.
 */
class ProfessionalTaxSlabController extends Controller
{
    private StatutoryPayrollRuleRepository $statutoryRules;

    public function __construct(StatutoryPayrollRuleRepository $statutoryRules)
    {
        $this->statutoryRules = $statutoryRules;
    }

    public function store(Request $request)
    {
        $this->statutoryRules->createProfessionalTaxSlab($this->validated($request));

        return $this->saved($request, __('messages.professional_tax.saved'));
    }

    public function update(Request $request, ProfessionalTaxSlab $professionalTaxSlab)
    {
        $this->statutoryRules->updateProfessionalTaxSlab($professionalTaxSlab, $this->validated($request));

        return $this->saved($request, __('messages.professional_tax.updated'));
    }

    public function destroy(Request $request, ProfessionalTaxSlab $professionalTaxSlab)
    {
        $this->statutoryRules->deleteProfessionalTaxSlab($professionalTaxSlab);

        return $this->saved($request, __('messages.professional_tax.deleted'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'state' => ['required', Rule::in(array_keys(PayrollConstants::indianStates()))],
            'gender' => ['nullable', Rule::in([PayrollConstants::GENDER_MALE, PayrollConstants::GENDER_FEMALE])],
            'min_gross' => ['required', 'numeric', 'min:0'],
            'max_gross' => ['nullable', 'numeric', 'min:0'],
            'monthly_amount' => ['required', 'numeric', 'min:0', 'max:10000'],
            'special_month' => ['nullable', 'integer', 'between:1,12'],
            'special_amount' => ['nullable', 'required_with:special_month', 'numeric', 'min:0', 'max:10000'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ], [], [
            'min_gross' => 'Earned gross from',
            'max_gross' => 'Earned gross up to',
            'monthly_amount' => 'PT per month',
            'special_amount' => 'Amount that month',
        ]);
        foreach (['gender', 'max_gross', 'special_month', 'special_amount', 'effective_to'] as $field) {
            $data[$field] = ($data[$field] ?? null) === '' ? null : ($data[$field] ?? null);
        }
        if ($data['special_month'] === null) {
            $data['special_amount'] = null;
        }
        if ($data['max_gross'] !== null && (float) $data['max_gross'] <= (float) $data['min_gross']) {
            throw ValidationException::withMessages(['max_gross' => __('messages.professional_tax.range')]);
        }
        $data['status'] = PayrollConstants::STATUS_ACTIVE;

        // The repository rejects a slab overlapping another in the same state and gender.

        return $data;
    }

    private function saved(Request $request, string $message)
    {
        return app(StatutoryPayrollRuleController::class)->respond($request, $message);
    }
}
