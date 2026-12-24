<?php

namespace App\Services;

use App\Models\PayrollComponent;
use App\Models\SalaryHead;
use App\Models\SalaryTreatment;
use App\Support\PayrollConstants;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Salary head master: a head and its payroll rule (formula head_<code>) are added, changed and
 * removed together, so its amount is paid or cut like HRA.
 *
 * Removing a head that employees have keeps its history: their rate rows stay (Salary Master
 * history), transferred salaries keep their lines and frozen payslips; from then on it is no
 * longer part of any salary, like an inactive head (App\Support\SalaryStructure).
 */
class SalaryHeadService
{
    /** @param  array  $data  head fields, plus 'categories' (int[], [] = every Employee Category) */
    public function create(array $data): SalaryHead
    {
        $categories = $data['categories'] ?? null;
        unset($data['categories']);

        return DB::transaction(function () use ($data, $categories) {
            $head = SalaryHead::create($data + ['code' => $this->uniqueCode($data['name']), 'is_system' => false, 'is_active' => true]);
            $component = PayrollComponent::create([
                'code' => $head->variable(),
                'name' => $head->name,
                'component_type' => $this->componentType($head),
                'calculation_type' => PayrollConstants::CALCULATION_FORMULA,
                'formula' => $head->variable(),
                'amount' => 0,
                'sequence' => $head->sequence,
                'is_active' => $head->is_active,
                'salary_treatment_id' => $this->treatment($head)->id,
            ]);
            // The head and its payroll rule are for the same Employee Categories.
            if ($categories !== null) {
                $head->syncCategories($categories);
                $component->syncCategories($categories);
            }

            return $head;
        });
    }

    public function update(SalaryHead $head, array $data): SalaryHead
    {
        $categories = $data['categories'] ?? null;
        unset($data['categories']);
        // Built-in heads stay what payroll expects them to be (for every category): only the name, order and Other can change.
        if ($head->is_system) {
            unset($data['add_deduct'], $data['is_active']);
            $categories = null;
        }

        return DB::transaction(function () use ($head, $data, $categories) {
            $head->update($data);
            $component = $head->is_system ? null : $this->componentOf($head);
            if ($categories !== null) {
                $head->syncCategories($categories);
                optional($component)->syncCategories($categories);
            }
            // Its payroll rule follows the name and Add / Deduct.
            if (! $head->is_system) {
                optional($component)->update([
                    'name' => $head->name,
                    'component_type' => $this->componentType($head),
                    'salary_treatment_id' => $this->treatment($head)->id,
                    'is_active' => $head->is_active,
                ]);
            }

            return $head;
        });
    }

    /** Removes the head even when employees have it; their history stays (see the class note). */
    public function delete(SalaryHead $head): void
    {
        if ($head->is_system) {
            throw ValidationException::withMessages(['salary_head' => __('messages.salary_master.head_system')]);
        }

        DB::transaction(function () use ($head) {
            optional($this->componentOf($head))->delete();
            $head->delete();
        });
    }

    /** The payroll rule that pays / cuts this head. */
    private function componentOf(SalaryHead $head): ?PayrollComponent
    {
        return PayrollComponent::withoutGlobalScope(PayrollComponent::scopeName())->where('formula', $head->variable())->first();
    }

    /** "Washing Allowance" -> washing_allowance (washing_allowance_2 when taken). */
    private function uniqueCode(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_'), 30, '') ?: 'head';
        $code = $base;
        // Every head and rule, whatever their category: codes are unique across all of them.
        for ($i = 2; SalaryHead::withoutGlobalScopes()->where('code', $code)->exists() || PayrollComponent::withoutGlobalScopes()->where('code', SalaryHead::VARIABLE_PREFIX . $code)->exists(); $i++) {
            $code = $base . '_' . $i;
        }

        return $code;
    }

    private function componentType(SalaryHead $head): string
    {
        return $head->isAdd() ? PayrollConstants::COMPONENT_EARNING : PayrollConstants::COMPONENT_DEDUCTION;
    }

    private function treatment(SalaryHead $head): SalaryTreatment
    {
        return SalaryTreatment::where('code', $head->isAdd() ? PayrollConstants::TREATMENT_EARNING : PayrollConstants::TREATMENT_EMPLOYEE_DEDUCTION)->firstOrFail();
    }
}
