<?php

namespace App\Repositories;

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\ReportTemplate;
use App\Models\User;
use App\Reports\Datasets\BonusPlanDataset;
use Illuminate\Support\Collection;

/** Saved reports of the report builder, and the lists its filters offer. */
class ReportTemplateRepository
{
    public function create(User $user, string $name, array $params, bool $shared): ReportTemplate
    {
        return ReportTemplate::create([
            'name' => $name,
            'dataset' => $params['dataset'],
            'params' => $params,
            'shared' => $shared,
            'created_by' => $user->id,
        ]);
    }

    public function delete(ReportTemplate $template): void
    {
        $template->delete();
    }

    /** Shared reports and the user's own, by name; the bonus report only while bonus is switched on. */
    public function visibleTo(User $user): Collection
    {
        return ReportTemplate::with('creator')
            ->where(function ($query) use ($user) {
                $query->where('shared', true)->orWhere('created_by', $user->id);
            })
            ->orderBy('name')
            ->get()
            ->filter(function (ReportTemplate $template) {
                return ($template->params['dataset'] ?? null) !== BonusPlanDataset::KEY || config('payroll.payroll_rules.bonus.enabled');
            })
            ->values();
    }

    /** Departments, employees and leave types for the report filters. */
    public function filterOptions(): array
    {
        return [
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'employees' => Employee::orderBySerial()->get(['id', 'serial_no', 'name', 'employee_code', 'status']),
            'leaveTypes' => LeaveType::orderBy('name')->pluck('name', 'id'),
        ];
    }
}
