<?php

namespace App\Tables;

use App\Models\LeaveType;
use App\Support\PayrollConstants;
use Illuminate\Database\Eloquent\Builder;

class LeaveTypesTable extends StatusMasterTable
{
    use Concerns\CompanyWideMasterTable;
    public function key(): string { return 'leave_types'; }

    public function permission(): string { return 'leaves.view'; }

    protected function query(): Builder { return LeaveType::query(); }

    public function rowsView(): string { return 'attendance.partials.leave-type-rows'; }

    protected function sorts(): array
    {
        return ['name' => 'name', 'code' => 'code', 'paid' => 'is_paid', 'quota' => 'annual_quota', 'status' => 'status'];
    }

    protected function searchColumns(): array { return ['code', 'name']; }

    public function csvColumns(): array
    {
        return [
            'Code' => function ($t) { return $t->code; },
            'Leave Type' => function ($t) { return $t->name; },
            'Paid' => function ($t) { return $t->is_paid ? 'Paid' : 'Unpaid'; },
            'Annual Quota' => function ($t) { return (float) $t->annual_quota; },
            'Status' => function ($t) { return PayrollConstants::statusLabel($t->status); },
        ];
    }
}
