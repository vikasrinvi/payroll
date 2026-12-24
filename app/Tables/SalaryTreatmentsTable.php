<?php

namespace App\Tables;

use App\Models\SalaryTreatment;
use Illuminate\Database\Eloquent\Builder;

/** Salary treatment master on the Formula Rules page. */
class SalaryTreatmentsTable extends ServerTable
{
    use Concerns\CompanyWideMasterTable;
    public function key(): string
    {
        return 'salary_treatments';
    }

    public function permission(): string
    {
        return 'payroll_components.view';
    }

    protected function query(): Builder
    {
        return SalaryTreatment::query()->withCount('components');
    }

    public function rowsView(): string
    {
        return 'payroll.partials.treatment-rows';
    }

    protected function sorts(): array
    {
        return [
            'name' => 'name',
            'code' => 'code',
            'effect' => 'effect',
            'used_by' => 'components_count',
        ];
    }

    protected function searchColumns(): array
    {
        return ['name', 'code'];
    }

    public function filters(): array
    {
        return [
            'effect' => ['label' => 'Effect', 'options' => SalaryTreatment::effectOptions()],
        ];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        if ($name === 'effect') {
            $query->whereIn('effect', $values);
        }
    }

    public function csvColumns(): array
    {
        return [
            'Name' => function ($treatment) { return $treatment->name; },
            'Code' => function ($treatment) { return $treatment->code; },
            'Effect on salary' => function ($treatment) { return SalaryTreatment::effectOptions()[$treatment->effect] ?? $treatment->effect; },
            'Used by rules' => function ($treatment) { return $treatment->components_count; },
        ];
    }
}
