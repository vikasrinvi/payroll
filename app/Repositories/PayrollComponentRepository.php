<?php

namespace App\Repositories;

use App\Models\PayrollComponent;
use App\Models\SalaryTreatment;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PayrollComponentRepository
{

    /** @param  array  $data  rule fields, plus 'categories' (int[], [] = every Employee Category) */
    public function create(array $data): PayrollComponent
    {
        $categories = $data['categories'] ?? null;
        unset($data['categories']);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($data, $categories) {
            $component = PayrollComponent::create($data);
            if ($categories !== null) {
                $component->syncCategories($categories);
            }

            return $component;
        });
    }

    public function update(PayrollComponent $component, array $data): PayrollComponent
    {
        $categories = $data['categories'] ?? null;
        unset($data['categories']);
        \Illuminate\Support\Facades\DB::transaction(function () use ($component, $data, $categories) {
            $component->update($data);
            if ($categories !== null) {
                $component->syncCategories($categories);
            }
        });

        return $component;
    }

    public function activate(PayrollComponent $component): PayrollComponent
    {
        $component->update(['is_active' => true]);

        return $component;
    }

    public function deactivate(PayrollComponent $component): PayrollComponent
    {
        $component->update(['is_active' => false]);

        return $component;
    }

    public function treatmentIdByCode(string $code): ?int
    {
        $id = SalaryTreatment::where('code', $code)->value('id');

        return $id ? (int) $id : null;
    }

    /** Formula variable names of the salary heads, in their order. */
    public function salaryHeadVariables(): array
    {
        return \App\Models\SalaryHead::withoutGlobalScope(\App\Models\SalaryHead::scopeName())->orderBy('sequence')->get()->map->variable()->all();
    }

    public function createTreatment(array $data): SalaryTreatment
    {
        return SalaryTreatment::create($data);
    }

    public function updateTreatment(SalaryTreatment $treatment, array $data): SalaryTreatment
    {
        $treatment->update($data);
        // Lines using it follow the new effect.
        $treatment->components()->get()->each(function ($component) use ($treatment) {
            $component->update(['pay_treatment' => $treatment->effect]);
        });

        return $treatment;
    }

    /** Only a treatment no Formula Rule line uses can be removed. */
    public function deleteTreatment(SalaryTreatment $treatment): void
    {
        $used = $treatment->components()->count();
        if ($used > 0) {
            throw ValidationException::withMessages(['salary_treatment' => __('messages.salary_treatment.in_use', ['count' => $used])]);
        }
        $treatment->delete();
    }
}
