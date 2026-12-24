<?php

namespace App\Http\Controllers;

use App\Models\SalaryTreatment;
use App\Repositories\PayrollComponentRepository;
use App\Support\PayrollConstants;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Salary treatment master (Formula Rules page): a name and its effect on the salary.
 * Also added from the "+" next to Salary Treatment in the Add Rule form.
 */
class SalaryTreatmentController extends Controller
{
    private PayrollComponentRepository $components;

    public function __construct(PayrollComponentRepository $components)
    {
        $this->components = $components;
    }

    public function store(Request $request)
    {
        $treatment = $this->components->createTreatment($this->validated($request));

        // Added from the "+" in the rule form: send back just the new option.
        if ($request->boolean('quick')) {
            return response()->json([
                'message' => __('messages.salary_treatment.saved'),
                'option' => ['value' => (string) $treatment->id, 'text' => $treatment->name],
            ]);
        }

        return $this->saved($request, __('messages.salary_treatment.saved'));
    }

    public function update(Request $request, SalaryTreatment $salaryTreatment)
    {
        $this->components->updateTreatment($salaryTreatment, $this->validated($request, $salaryTreatment));

        return $this->saved($request, __('messages.salary_treatment.updated'));
    }

    public function destroy(Request $request, SalaryTreatment $salaryTreatment)
    {
        $this->components->deleteTreatment($salaryTreatment);

        return $this->saved($request, __('messages.salary_treatment.deleted'));
    }

    private function validated(Request $request, ?SalaryTreatment $treatment = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', new \App\Rules\FieldRule('slug_code'), Rule::unique('salary_treatments', 'code')->ignore(optional($treatment)->id)],
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'effect' => ['required', Rule::in(array_keys(SalaryTreatment::effectOptions()))],
        ], [], ['effect' => 'Effect on salary']);
        $data['status'] = PayrollConstants::STATUS_ACTIVE;

        return $data;
    }

    /** Back to the Formula Rules page (it lists the salary treatments). */
    private function saved(Request $request, string $message)
    {
        return app(PayrollComponentController::class)->respond($request, $message);
    }
}
