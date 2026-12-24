<?php

namespace App\View\Composers;

use App\Models\BackgroundTask;
use App\Models\EmployeeCategory;
use App\Models\LeaveType;
use App\Models\SalaryHead;
use App\Models\SalaryTreatment;
use Illuminate\View\View;

/**
 * Fixed lists and switches of the masters that some views show (salary head kinds, leave codes, category
 * switches, task states…). The views get them here instead of calling the models themselves.
 */
class MasterDataComposer
{
    /** View name => what it gets. */
    public const VIEWS = [
        'payroll.components' => ['treatments', 'categoryChoices'],
        'payroll.partials.treatment-rows' => ['treatments'],
        'salary-master.index' => ['salaryHeads', 'categoryChoices'],
        'salary-master.quick' => ['salaryHeads'],
        'salary-master.partials.head-rows' => ['salaryHeads'],
        'attendance.quick' => ['leaveCodes'],
        'attendance.leaves' => ['compOff'],
        'attendance.leave-extra' => ['compOff'],
        'employees.index' => ['categorySwitches'],
        'employees.quick' => ['categorySwitches'],
        'organization.partials.lookup-rows' => ['categorySwitches'],
        'tasks.wait' => ['tasks'],
    ];

    public function compose(View $view): void
    {
        foreach (self::VIEWS[$view->name()] ?? [] as $group) {
            $view->with($this->{$group}());
        }
    }

    private function treatments(): array
    {
        return ['treatmentEffects' => SalaryTreatment::effectOptions()];
    }

    private function salaryHeads(): array
    {
        return ['basicHeadCode' => SalaryHead::BASIC, 'addDeductOptions' => SalaryHead::addDeductOptions()];
    }

    private function leaveCodes(): array
    {
        return ['earnedLeaveCode' => LeaveType::EARNED, 'coversEarnedCodes' => LeaveType::COVERS_EARNED];
    }

    private function compOff(): array
    {
        return ['compOffEnabled' => LeaveType::compOffEnabled()];
    }

    private function categorySwitches(): array
    {
        return ['categorySwitches' => EmployeeCategory::SWITCHES, 'categorySwitchMap' => EmployeeCategory::switchMap()];
    }

    /** Employee Categories a head / formula rule can be for (a category user: only their own). */
    private function categoryChoices(): array
    {
        return ['employeeCategoryOptions' => EmployeeCategory::forSelect()];
    }

    private function tasks(): array
    {
        return ['taskStatusLabels' => BackgroundTask::statusLabels()];
    }
}
