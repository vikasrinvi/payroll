<?php

namespace App\Tables;

use App\Models\StatutoryPayrollRule;
use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;

class StatutoryRulesTable extends StatusMasterTable
{
    use Concerns\CompanyWideMasterTable;
    public function key(): string
    {
        return 'statutory_payroll_rules';
    }

    public function permission(): string
    {
        return 'payroll_rules.view';
    }

    protected function query(): Builder
    {
        return StatutoryPayrollRule::query();
    }

    public function rowsView(): string
    {
        return 'payroll.partials.statutory-rule-rows';
    }

    protected function sorts(): array
    {
        return [
            'period' => 'effective_from',
            'type' => 'rule_type',
            'basis' => 'wage_basis',
            'ceiling' => 'wage_ceiling',
            'status' => 'status',
        ];
    }

    public function defaultSort(): array
    {
        return ['period', 'desc'];
    }

    protected function searchColumns(): array
    {
        return ['name', 'rule_type'];
    }

    public function filters(): array
    {
        return ['type' => ['label' => 'Type', 'options' => ['pf' => 'PF', 'esic' => 'ESIC']]] + parent::filters();
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        parent::applyFilter($query, $name, $values);
        if ($name === 'type') {
            $query->whereIn('rule_type', $values);
        }
    }

    public function csvColumns(): array
    {
        return [
            'Type' => function ($r) { return strtoupper($r->rule_type); },
            'Rule' => function ($r) { return $r->name; },
            'From' => function ($r) { return optional($r->effective_from)->format('d-m-Y'); },
            'To' => function ($r) { return $r->effective_to ? $r->effective_to->format('d-m-Y') : 'Current'; },
            'Wage Basis' => function ($r) { return $r->wage_basis === 'basic_da' ? 'Basic + DA' : 'Gross'; },
            'Wage Ceiling' => function ($r) { return (float) $r->wage_ceiling; },
            'Employee Rate %' => function ($r) { return round((float) $r->employee_rate * 100, 4); },
            'Employer Rate %' => function ($r) { return round((float) $r->employer_rate * 100, 4); },
            'Pension Rate %' => function ($r) { return round((float) $r->pension_rate * 100, 4); },
            'Status' => function ($r) { return PayrollConstants::statusLabel($r->status); },
        ];
    }
}
