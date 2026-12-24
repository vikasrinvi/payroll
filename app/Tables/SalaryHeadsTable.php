<?php

namespace App\Tables;

use App\Models\SalaryHead;
use Illuminate\Database\Eloquent\Builder;

/** Salary head master on the Salary Master page. */
class SalaryHeadsTable extends ServerTable
{
    use Concerns\CategoryLinkedRows;
    public function key(): string
    {
        return 'salary_heads';
    }

    public function permission(): string
    {
        return 'salary_heads.view';
    }

    protected function query(): Builder
    {
        return SalaryHead::query()->withCount('rates');
    }

    public function rowsView(): string
    {
        return 'salary-master.partials.head-rows';
    }

    protected function sorts(): array
    {
        return [
            'sequence' => 'sequence',
            'name' => 'name',
            'add_deduct' => 'add_deduct',
            'shown_in' => 'is_other',
            'status' => 'is_active',
            'used_in' => 'rates_count',
        ];
    }

    protected function searchColumns(): array
    {
        return ['name', 'code'];
    }

    public function filters(): array
    {
        return [
            'add_deduct' => ['label' => 'Add / Deduct', 'options' => array_map('strval', SalaryHead::addDeductOptions())],
            'shown_in' => ['label' => 'Shown in', 'options' => ['own' => 'Own column', 'other' => 'Other / Other Expense']],
            'kind' => ['label' => 'Kind', 'options' => ['system' => 'Built-in', 'custom' => 'Added']],
            'status' => ['label' => 'Status', 'options' => ['1' => 'Active', '0' => 'Inactive']],
        ];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        if ($name === 'add_deduct') {
            $query->whereIn('add_deduct', array_map('intval', $values));
        } elseif ($name === 'shown_in') {
            $query->whereIn('is_other', array_map(function ($value) {
                return $value === 'other';
            }, $values));
        } elseif ($name === 'kind') {
            $query->whereIn('is_system', array_map(function ($value) {
                return $value === 'system';
            }, $values));
        } elseif ($name === 'status') {
            $query->whereIn('is_active', array_map(function ($value) {
                return $value === '1';
            }, $values));
        }
    }

    public function csvColumns(): array
    {
        return [
            'Sequence' => function ($head) { return $head->sequence; },
            'Name' => function ($head) { return $head->name; },
            'Add / Deduct' => function ($head) { return SalaryHead::addDeductOptions()[$head->add_deduct] ?? ''; },
            'Shown in' => function ($head) { return $head->shownIn(); },
            'Built-in' => function ($head) { return $head->is_system ? 'Yes' : 'No'; },
            'Status' => function ($head) { return $head->is_active ? 'Active' : 'Inactive'; },
            'Salary rates' => function ($head) { return $head->rates_count; },
        ];
    }
}
