<?php

namespace App\Tables;

use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;

/** Shared bits for master lists that only have an Active / Inactive status. */
abstract class StatusMasterTable extends ServerTable
{
    public function filters(): array
    {
        return ['status' => ['label' => 'Status', 'options' => PayrollConstants::activeInactiveOptions()]];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        if ($name === 'status') {
            $query->whereIn('status', array_map('intval', $values));
        }
    }
}
