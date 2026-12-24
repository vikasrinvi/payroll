<?php

namespace App\Providers;

use App\Models\AttendanceEntry;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeSalaryRate;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollEmployee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Repositories\SettingRepository;
use App\Support\TableCache;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->singleton(SettingRepository::class);
        $this->app->singleton(\App\Support\ActivityLogger::class);
        $this->app->singleton(\App\Support\AttendanceLock::class);
        $this->app->singleton(\App\Support\PayrollSync::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Paginator::useBootstrap();
        // Every ->links() uses the app's pagination: « ‹ 1 2 … › » with the hidden pages under "…".
        Paginator::defaultView('shared.pagination-links');
        \App\Support\WeeklyOff::forget();
        \App\Models\Holiday::saved(function () {
            \App\Support\WeeklyOff::forget();
        });
        // An employee's own weekly off changed: saved "WO" days that are now working days are cleared.
        Employee::updated(function (Employee $employee) {
            if ($employee->wasChanged('weekly_off_day')) {
                app(\App\Repositories\AttendanceRepository::class)->resyncWeeklyOff($employee);
            }
        });

        // unique / exists validation rules skip deleted (soft-deleted) rows.
        $this->app['validator']->setPresenceVerifier(new \App\Validation\SoftDeleteAwarePresenceVerifier($this->app['db']));

        // Any change to these records makes cached Salary Master pages / report rows outdated.
        $watch = [
            Employee::class => ['salary-master', 'reports'],
            EmployeeSalaryRate::class => ['salary-master', 'reports'],
            \App\Models\SalaryHead::class => ['salary-master', 'reports'],
            Department::class => ['salary-master', 'reports'],
            PayrollEmployee::class => ['reports'],
            PayrollItem::class => ['reports'],
            PayrollRun::class => ['reports'],
            AttendanceEntry::class => ['reports'],
            LeaveRequest::class => ['reports'],
            LeaveType::class => ['reports'],
            Holiday::class => ['reports'],
        ];
        foreach ($watch as $model => $groups) {
            $model::saved(function () use ($groups) {
                TableCache::touch(...$groups);
            });
            $model::deleted(function () use ($groups) {
                TableCache::touch(...$groups);
            });
        }

        // Attendance of a month whose salary is transferred is final (last line of defence;
        // every screen also checks before saving and explains it).
        $lock = $this->app->make(\App\Support\AttendanceLock::class);
        PayrollEmployee::saved(function () use ($lock) {
            $lock->forget();
        });
        Employee::saved(function () use ($lock) {
            $lock->forget();
        });
        foreach (['saving', 'deleting'] as $event) {
            AttendanceEntry::$event(function (AttendanceEntry $entry) use ($lock) {
                $employeeId = (int) ($entry->employee_id ?: $entry->getOriginal('employee_id'));
                $lock->assertUnlocked($employeeId, $entry->getOriginal('attendance_date') ?: $entry->attendance_date, $entry->attendance_date);
                if (! $entry->exists || $entry->isDirty(['attendance_date', 'employee_id'])) {
                    $lock->assertAfterJoining($employeeId, $entry->attendance_date);
                }
            });
        }
        // Salary follows attendance, leave and salary changes (App\Support\PayrollSync, run by middleware SyncPayroll).
        $sync = $this->app->make(\App\Support\PayrollSync::class);
        foreach (['saved', 'deleted', 'restored'] as $event) {
            AttendanceEntry::$event(function (AttendanceEntry $entry) use ($sync) {
                $sync->touch((int) $entry->employee_id, $entry->attendance_date);
                if ($entry->getOriginal('attendance_date') && $entry->wasChanged('attendance_date')) {
                    $sync->touch((int) $entry->getOriginal('employee_id'), $entry->getOriginal('attendance_date'));
                }
            });
            // Salary Master rate: every month from its date (the older date when it moved).
            EmployeeSalaryRate::$event(function (EmployeeSalaryRate $rate) use ($sync) {
                $from = collect([$rate->effective_from, $rate->getOriginal('effective_from')])->filter()->min();
                $sync->touchEmployeeFrom((int) $rate->employee_id, $from);
            });
            // A head removed, brought back, stopped or turned Add / Deduct changes the unreleased salaries
            // of the employees who have it (only theirs: other salaries do not change).
            \App\Models\SalaryHead::$event(function (\App\Models\SalaryHead $head) use ($sync, $event) {
                if ($event === 'saved' && ! $head->wasChanged(['add_deduct', 'is_active'])) {
                    return;
                }
                EmployeeSalaryRate::where('salary_head_id', $head->id)->distinct()->pluck('employee_id')
                    ->each(function ($employeeId) use ($sync) {
                        $sync->touchDrafts((int) $employeeId);
                    });
            });
            Holiday::$event(function (Holiday $holiday) use ($sync) {
                if ($holiday->type === 'weekly_off') {
                    $sync->touchDrafts();
                } else {
                    $sync->touchMonth($holiday->holiday_date);
                    $sync->touchMonth($holiday->getOriginal('holiday_date'));
                }
            });
        }
        Employee::updated(function (Employee $employee) use ($sync) {
            // A corrected joining date changes past months too; the rest applies from now on.
            if ($employee->wasChanged('joining_date')) {
                $sync->touchEmployeeFrom($employee->id, collect([$employee->joining_date, $employee->getOriginal('joining_date')])->filter()->min());
            }
            if ($employee->wasChanged(['weekly_off_day', 'pf_rule_id', 'pf_applicable', 'esic_applicable', 'status', 'separation_date', 'work_state', 'pt_applicable', 'income_tax_applicable', 'employee_category_id'])) {
                $sync->touchDrafts($employee->id);
            }
        });
        // A category's salary switches (Leave Pay Rule, PF, ESIC) changed: its employees' unreleased salaries follow.
        \App\Models\EmployeeCategory::updated(function (\App\Models\EmployeeCategory $category) use ($sync) {
            if ($category->wasChanged(array_keys(\App\Models\EmployeeCategory::SWITCHES))) {
                Employee::where('employee_category_id', $category->id)->pluck('id')->each(function ($employeeId) use ($sync) {
                    $sync->touchDrafts((int) $employeeId);
                });
            }
        });

        // Activity log: every add / change / remove of tracked records, written when the request ends.
        $logger = $this->app->make(\App\Support\ActivityLogger::class);
        foreach (array_keys(\App\Support\ActivityLogger::MODELS) as $model) {
            foreach (['created', 'updated', 'deleted'] as $event) {
                $model::$event(function ($record) use ($logger, $event) {
                    $logger->modelEvent($record, $event);
                });
            }
        }
        $this->app->terminating(function () use ($logger) {
            $logger->flush();
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) use ($logger) {
            $logger->log('login', 'login', $event->user->name . ' (' . $event->user->email . ')');
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($event) use ($logger) {
            if ($event->user) {
                $logger->log('login', 'logout', $event->user->name . ' (' . $event->user->email . ')', [], null, [], $event->user);
            }
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, function ($event) use ($logger) {
            $logger->log('login', 'login_failed', (string) ($event->credentials['email'] ?? ''));
        });
        // Values the views show but must not fetch themselves (app/View/Composers).
        View::composer('layouts.app', \App\View\Composers\LayoutComposer::class);
        View::composer([
            'attendance.index', 'attendance.quick', 'employees.quick',
            'salary-master.index', 'salary-master.quick', 'payroll.quick-adjust', 'payroll.reports',
        ], \App\View\Composers\CategoryFilterComposer::class);
        View::composer('attendance.partials.revert-month', \App\View\Composers\RevertMonthComposer::class);
        View::composer(['payroll.reports', 'payroll.reports-result', 'payroll.reports-pdf'], \App\View\Composers\ReportViewComposer::class);
        View::composer(array_keys(\App\View\Composers\MasterDataComposer::VIEWS), \App\View\Composers\MasterDataComposer::class);
        // @permission('code') … @endpermission: shown only when the signed-in user has that permission.
        \Illuminate\Support\Facades\Blade::if('permission', function (string $code) {
            $user = auth()->user();

            return $user ? $user->canAccess($code) : false;
        });
        View::composer('*', function ($view) {
            // The signed-in user's own look over the company settings; PDFs and reports read the company values.
            $user = auth()->user();
            $settings = app(SettingRepository::class)->forUser($user);
            // Who is signed in and what they may do, for the views (they never ask auth() themselves).
            $view->with('currentUser', $user);
            $view->with('can', function ($code) use ($user) {
                return $user ? $user->canAccess($code) : false;
            });

            $view->with('appSettings', $settings);
            $view->with('navSections', config('payroll.nav_sections'));
        });
    }
}
