<?php

namespace App\Tables;

use App\Models\PayrollComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PayrollComponentsTable extends ServerTable
{
    use Concerns\CategoryLinkedRows {
        viewData as categoryViewData;
    }

    public function key(): string
    {
        return 'payroll_components';
    }

    public function permission(): string
    {
        return 'payroll_components.view';
    }

    protected function query(): Builder
    {
        return PayrollComponent::shown();
    }

    public function rowsView(): string
    {
        return 'payroll.partials.component-rows';
    }

    protected function sorts(): array
    {
        return [
            'order' => 'sequence',
            'name' => 'name',
            'type' => 'component_type',
            'treatment' => 'pay_treatment',
            'status' => 'is_active',
        ];
    }

    protected function searchColumns(): array
    {
        return ['name', 'code', 'formula'];
    }

    public function filters(): array
    {
        return [
            'type' => ['label' => 'Type', 'options' => [
                'earning' => 'Earning', 'deduction' => 'Deduction', 'contribution' => 'Contribution', 'provision' => 'Provision',
            ]],
            'treatment' => ['label' => 'Treatment', 'options' => config('payroll.pay_treatments', [])],
            'active' => ['label' => 'Status', 'options' => ['1' => 'Active', '0' => 'Inactive']],
        ];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        if ($name === 'type') {
            $query->whereIn('component_type', $values);
        } elseif ($name === 'treatment') {
            $query->whereIn('pay_treatment', $values);
        } elseif ($name === 'active') {
            $query->whereIn('is_active', array_map(function ($value) {
                return $value === '1';
            }, $values));
        }
    }

    public function viewData(Collection $rows): array
    {
        // Keep the categories / lock of each row (CategoryLinkedRows) along with the treatment names.
        return array_merge($this->categoryViewData($rows), ['payTreatmentLabels' => config('payroll.pay_treatments', [])]);
    }

    public function csvColumns(): array
    {
        return [
            'Order' => function ($c) { return $c->sequence; },
            'Code' => function ($c) { return $c->code; },
            'Rule' => function ($c) { return $c->name; },
            'Type' => function ($c) { return ucfirst($c->component_type); },
            'Treatment' => function ($c) { return config('payroll.pay_treatments.' . $c->pay_treatment, $c->pay_treatment); },
            'Formula / Amount' => function ($c) { return $c->calculation_type === 'fixed' ? (float) $c->amount : $c->formula; },
            'Status' => function ($c) { return $c->is_active ? 'Active' : 'Inactive'; },
        ];
    }
}
