<?php

namespace App\Repositories;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeeLoanRecovery;
use App\Models\LeavePayRule;
use App\Models\LeaveRequest;
use App\Models\PayrollComponent;
use App\Models\PayrollEmployee;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\PayrollRun;
use App\Models\ProfessionalTaxSlab;
use App\Models\SalaryAdjustment;
use App\Models\StatutoryPayrollRule;
use App\Services\PayrollFormulaService;
use App\Services\PayrollPolicyService;
use App\Support\ActivityLogger;
use App\Support\PayrollConstants;
use App\Support\SalaryStructure;
use App\Support\TableCache;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollRunRepository
{
    private PayrollPolicyService $payrollPolicy;
    private PayrollFormulaService $formulas;

    public function __construct(PayrollPolicyService $payrollPolicy, PayrollFormulaService $formulas)
    {
        $this->payrollPolicy = $payrollPolicy;
        $this->formulas = $formulas;
    }

    public function sheetData(string $selectedMonth): array
    {
        $selectedPeriod = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth();
        $latestRunForMonth = PayrollRun::whereHas('period', function ($query) use ($selectedMonth) {
                $query->where('period_key', $selectedMonth);
            })
            ->orderByDesc('revision')
            ->first();

        $registerRows = $latestRunForMonth
            ? PayrollEmployee::with(['employee.category', 'run.period', 'items'])
                ->where('payroll_run_id', $latestRunForMonth->id)
                ->get()
                // Sr. No. order; employees without one last, by code.
                ->sortBy(function (PayrollEmployee $payrollEmployee) {
                    $employee = $payrollEmployee->employee;

                    return \App\Models\Employee::serialSortKey($employee);
                })
                ->values()
            : collect();

        $eligibleEmployees = Employee::employedFrom($selectedPeriod->copy()->startOfMonth())
            ->whereDate('joining_date', '<=', $selectedPeriod->copy()->endOfMonth()->toDateString())
            ->orderBySerial()
            ->get();

        return [
            'registerRows' => $registerRows,
            'latestRunForMonth' => $latestRunForMonth,
            'eligibleEmployees' => $eligibleEmployees,
            'selectedMonth' => $selectedMonth,
            'isCompletedMonth' => $selectedPeriod->lt(Carbon::today()->startOfMonth()),
            'readiness' => $this->monthReadiness($selectedMonth, $registerRows),
        ];
    }

    /**
     * Plain-language checklist for one salary month: who cannot get salary and why,
     * how many working days still have no attendance, pending leaves, and
     * how far generation / release has gone.
     */
    public function monthReadiness(string $selectedMonth, ?Collection $registerRows = null): array
    {
        $start = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        if ($registerRows === null) {
            $run = PayrollRun::whereHas('period', function ($query) use ($selectedMonth) {
                    $query->where('period_key', $selectedMonth);
                })
                ->orderByDesc('revision')
                ->first();
            $registerRows = $run ? PayrollEmployee::where('payroll_run_id', $run->id)->get() : collect();
        }

        $employees = Employee::with(['category', 'salaryRates' => function ($query) use ($start, $end) {
                $query->overlapping($start->toDateString(), $end->toDateString());
            }])
            ->employedFrom($start)
            ->whereDate('joining_date', '<=', $end->toDateString())
            ->orderBySerial()
            ->get();

        $missingSalary = $employees->filter(function (Employee $employee) {
            return $employee->salaryRates->isEmpty();
        })->values();

        $unmarked = collect();
        foreach ($this->unmarkedDays($employees, $start, $end) as $employeeId => $days) {
            $unmarked->put($employeeId, ['employee' => $employees->firstWhere('id', $employeeId), 'days' => $days]);
        }

        $pendingLeaves = LeaveRequest::where('status', PayrollConstants::LEAVE_PENDING)
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->count();

        $generatedIds = $registerRows->pluck('employee_id')->all();
        $readyEmployees = $employees->filter(function (Employee $employee) {
            return $employee->salaryRates->isNotEmpty();
        });

        return [
            'month_label' => $start->format('F Y'),
            'is_completed' => $start->lt(Carbon::today()->startOfMonth()),
            'employees' => $employees,
            'eligible_count' => $employees->count(),
            'missing_salary' => $missingSalary,
            'unmarked' => $unmarked,
            'unmarked_days' => $unmarked->sum('days'),
            'pending_leaves' => $pendingLeaves,
            'generated_count' => $registerRows->count(),
            'not_generated' => $readyEmployees->reject(function (Employee $employee) use ($generatedIds) {
                return in_array($employee->id, $generatedIds, true);
            })->values(),
            'released_count' => $registerRows->where('status', PayrollConstants::PAYROLL_PAID)->count(),
            'pending_release_count' => $registerRows->where('status', '!=', PayrollConstants::PAYROLL_PAID)->count(),
        ];
    }

    /**
     * The earliest month before this one with salaries still to transfer: ['month', 'label', 'count'], or null.
     * An untransferred salary is not transferred any more, so it holds the next month back too until it is
     * transferred again. Employees with no salary made that month do not, or a month nobody fills would stop
     * payroll for ever.
     */
    public function earlierMonthNotTransferred(string $month): ?array
    {
        if (! config('payroll.payroll_rules.require_previous_month_transfer', true)) {
            return null;
        }
        $runs = PayrollRun::with('period')
            ->whereHas('period', function ($query) use ($month) {
                $query->where('period_key', '<', $month);
            })
            ->orderByDesc('revision')
            ->get()
            ->unique(function (PayrollRun $run) {
                return $run->period->period_key;
            })
            ->sortBy(function (PayrollRun $run) {
                return $run->period->period_key;
            });
        foreach ($runs as $run) {
            $count = PayrollEmployee::where('payroll_run_id', $run->id)
                ->where('status', '!=', PayrollConstants::PAYROLL_PAID)
                ->count();
            if ($count) {
                $key = $run->period->period_key;

                return ['month' => $key, 'label' => Carbon::createFromFormat('Y-m', $key)->format('F Y'), 'count' => $count];
            }
        }

        return null;
    }

    /**
     * The same readiness for the Employee Categories picked on the register (none picked = everyone).
     * Generate and Transfer All work on the whole month, so they keep using monthReadiness().
     */
    public function readinessForCategories(array $readiness, array $categories, Collection $registerRows, string $selectedMonth): array
    {
        if (! $categories) {
            return $readiness;
        }
        $picked = function (Employee $employee) use ($categories) {
            return in_array(\App\Support\CategoryFilter::key($employee), $categories, true);
        };
        $ids = $readiness['employees']->filter($picked)->pluck('id')->all();
        $rows = $registerRows->whereIn('employee_id', $ids);
        $start = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth();

        return array_merge($readiness, [
            'eligible_count' => count($ids),
            'missing_salary' => $readiness['missing_salary']->filter($picked)->values(),
            'unmarked' => $readiness['unmarked']->filter(function ($row) use ($picked) {
                return $picked($row['employee']);
            }),
            'unmarked_days' => $readiness['unmarked']->filter(function ($row) use ($picked) {
                return $picked($row['employee']);
            })->sum('days'),
            'pending_leaves' => LeaveRequest::where('status', PayrollConstants::LEAVE_PENDING)
                ->whereIn('employee_id', $ids)
                ->whereDate('start_date', '<=', $start->copy()->endOfMonth()->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->count(),
            'generated_count' => $rows->count(),
            'not_generated' => $readiness['not_generated']->filter($picked)->values(),
            'released_count' => $rows->where('status', PayrollConstants::PAYROLL_PAID)->count(),
            'pending_release_count' => $rows->where('status', '!=', PayrollConstants::PAYROLL_PAID)->count(),
        ]);
    }

    /**
     * One button for the whole month: salaries of employees who were missed are
     * generated first, then every unreleased salary is released as it stands.
     * Already released salaries are never touched, and salaries whose attendance is
     * not fully marked are held back.
     */
    public function releaseAll(string $periodMonth): array
    {
        return DB::transaction(function () use ($periodMonth) {
            $run = $this->calculateDraft($periodMonth, false);
            $generated = (int) $run->generated_count;
            $held = (int) $run->skipped_count;
            // Report-only counters; they are not columns and must not be saved with the run.
            unset($run->generated_count, $run->recalculated_count, $run->skipped_count);

            $start = Carbon::createFromFormat('Y-m', $periodMonth)->startOfMonth();
            $rows = PayrollEmployee::with('employee')
                ->where('payroll_run_id', $run->id)
                ->where('status', '!=', PayrollConstants::PAYROLL_PAID)
                ->lockForUpdate()
                ->get();
            $unmarked = $this->unmarkedDays($rows->pluck('employee')->filter()->values(), $start, $start->copy()->endOfMonth());
            $rows = $rows->reject(function (PayrollEmployee $row) use ($unmarked) {
                return isset($unmarked[$row->employee_id]);
            });
            $held += count($unmarked);

            foreach ($rows as $row) {
                $row->update([
                    'status' => PayrollConstants::PAYROLL_PAID,
                    'settled_at' => now(),
                ]);
            }

            $this->syncRunStatus($run);

            return [
                'released' => $rows->count(),
                'generated' => $generated,
                'held' => $held,
            ];
        });
    }

    /** Release one employee's salary: from now on it is final and the payslip is visible. */
    public function releaseEmployee(PayrollEmployee $payrollEmployee): PayrollEmployee
    {
        return DB::transaction(function () use ($payrollEmployee) {
            $row = $this->lockEditable($payrollEmployee, true);
            // An untransferred salary goes back as it was paid (its attendance was checked the first time).
            if (! $row->isUntransferred()) {
                $start = Carbon::parse($row->run->period->start_date)->startOfDay();
                $this->assertAttendanceMarked($row->employee, $start, Carbon::parse($row->run->period->end_date)->startOfDay());
            }
            $row->update([
                'status' => PayrollConstants::PAYROLL_PAID,
                'settled_at' => now(),
            ]);
            $this->syncRunStatus($row->run);

            return $row;
        });
    }

    /**
     * Untransfer All of a month (latest run): every transferred salary goes back to not transferred, each ONCE
     * like Untransfer; one already untransferred before is left transferred and named. Nothing else changes.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: array} [untransferred rows, names skipped]
     */
    public function untransferAll(string $month): array
    {
        return DB::transaction(function () use ($month) {
            $run = PayrollRun::whereHas('period', function ($query) use ($month) {
                $query->where('period_key', $month);
            })->orderByDesc('revision')->first();
            if (! $run) {
                return [collect(), []];
            }
            $rows = PayrollEmployee::with(['run.period', 'employee'])->where('payroll_run_id', $run->id)
                ->where('status', PayrollConstants::PAYROLL_PAID)->lockForUpdate()->get();
            $done = collect();
            $skipped = [];
            foreach ($rows as $row) {
                if ($row->untransferred_at !== null) {
                    $skipped[] = optional($row->employee)->name;
                    continue;
                }
                $row->update([
                    'status' => PayrollConstants::PAYROLL_CALCULATED,
                    'untransferred_at' => now(),
                    'untransferred_by' => optional(auth()->user())->id,
                ]);
                $done->push($row);
            }
            $this->syncRunStatus($run);

            return [$done, $skipped];
        });
    }

    /**
     * Untransfer: a transferred salary goes back to not transferred, ONCE. Nothing else changes: its amounts,
     * lines, payslip, loan EMIs and corrections stay exactly as paid, and nothing recalculates it; it can only
     * be transferred again. (The password check and the log are done by the controller.)
     */
    public function untransfer(PayrollEmployee $payrollEmployee): PayrollEmployee
    {
        return DB::transaction(function () use ($payrollEmployee) {
            $row = PayrollEmployee::with(['run.period', 'employee'])->lockForUpdate()->findOrFail($payrollEmployee->id);
            $name = optional($row->employee)->name;
            if ((int) $row->status !== PayrollConstants::PAYROLL_PAID) {
                throw ValidationException::withMessages(['salary' => __('messages.payroll.untransfer_not_transferred', ['name' => $name])]);
            }
            if ($row->untransferred_at !== null) {
                throw ValidationException::withMessages(['salary' => __('messages.payroll.untransfer_once', ['name' => $name])]);
            }
            $row->update([
                'status' => PayrollConstants::PAYROLL_CALCULATED,
                'untransferred_at' => now(),
                'untransferred_by' => optional(auth()->user())->id,
            ]);
            $this->syncRunStatus($row->run);

            return $row;
        });
    }

    /**
     * Generate / refresh salaries of a month.
     *
     * - Employees without a salary row get one.
     * - With $refreshExisting, unreleased rows are recalculated IN PLACE (same
     *   record, manual adjustments kept), so nothing is deleted and re-created.
     * - Released (paid) rows are final and are never changed.
     * - $onlyExisting: just the unreleased rows already there are recalculated; nobody is added or removed
     *   (the automatic refresh when the register or run is opened).
     */
    public function calculateDraft(string $periodMonth, bool $refreshExisting = true, bool $onlyExisting = false): PayrollRun
    {
        return DB::transaction(function () use ($periodMonth, $refreshExisting, $onlyExisting) {
            $month = Carbon::createFromFormat('Y-m', $periodMonth)->startOfMonth();
            $start = $month->copy()->startOfMonth();
            $end = $month->copy()->endOfMonth();
            $run = $this->runForMonth($month);

            $existing = PayrollEmployee::with('items')
                ->where('payroll_run_id', $run->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('employee_id');

            $generatedCount = 0;
            $recalculatedCount = 0;
            $skippedCount = 0;
            $eligibleIds = [];

            $this->eligibleEmployeesQuery($start, $end)
                ->orderBySerial()
                ->when($onlyExisting, function ($query) use ($existing) {
                    $query->whereIn('id', $existing->keys());
                })
                ->chunk(100, function ($employees) use ($run, $start, $end, $existing, $refreshExisting, &$generatedCount, &$recalculatedCount, &$skippedCount, &$eligibleIds) {
                    $unmarked = $this->unmarkedDays($employees, $start, $end);
                    foreach ($employees as $employee) {
                        $eligibleIds[] = $employee->id;
                        $row = $existing->get($employee->id);

                        // Transferred or untransferred salaries keep their amounts as paid.
                        if ($row && ($row->keepsPaidAmounts() || ! $refreshExisting)) {
                            continue;
                        }
                        // Attendance not fully marked: no salary yet (an unmarked day must not count as paid).
                        if (isset($unmarked[$employee->id])) {
                            $skippedCount++;
                            continue;
                        }

                        if ($this->calculateEmployee($run, $employee, $start, $end, $row)) {
                            $row ? $recalculatedCount++ : $generatedCount++;
                        }
                    }
                });

            if ($refreshExisting && ! $onlyExisting) {
                // Unreleased rows of people who are no longer eligible (salary removed, separated…).
                $stale = $existing->filter(function (PayrollEmployee $row) use ($eligibleIds) {
                    return ! $row->keepsPaidAmounts() && ! in_array($row->employee_id, $eligibleIds, true);
                });
                if ($stale->isNotEmpty()) {
                    PayrollItem::whereIn('payroll_employee_id', $stale->pluck('id'))->delete();
                    EmployeeLoanRecovery::whereIn('payroll_employee_id', $stale->pluck('id'))->delete();
                    PayrollEmployee::whereIn('id', $stale->pluck('id'))->delete();
                    TableCache::touch('reports');
                }
            }

            $this->syncRunStatus($run);
            $run->generated_count = $generatedCount;
            $run->recalculated_count = $recalculatedCount;
            $run->skipped_count = $skippedCount;

            return $run;
        });
    }

    /** Recalculate one unreleased salary from current salary master / attendance / leave. */
    /** Salary of one employee for a month ("Generate" on a row that has none yet), same rules as the whole month. */
    public function generateEmployee(Employee $employee, string $periodMonth): PayrollEmployee
    {
        return DB::transaction(function () use ($employee, $periodMonth) {
            $month = Carbon::createFromFormat('Y-m', $periodMonth)->startOfMonth();
            $start = $month->copy()->startOfMonth();
            $end = $month->copy()->endOfMonth();
            if (! $this->eligibleEmployeesQuery($start, $end)->whereKey($employee->id)->exists()) {
                throw ValidationException::withMessages(['salary' => __('messages.payroll.not_eligible', ['name' => $employee->name, 'month' => $month->format('F Y')])]);
            }

            $run = $this->runForMonth($month);
            $row = PayrollEmployee::where('payroll_run_id', $run->id)->where('employee_id', $employee->id)->lockForUpdate()->first();
            if ($row && $row->keepsPaidAmounts()) {
                throw ValidationException::withMessages(['salary' => __($row->isUntransferred() ? 'messages.payroll.untransferred_locked' : 'messages.payroll.locked', ['name' => $employee->name])]);
            }
            $this->assertAttendanceMarked($employee, $start, $end);
            $this->calculateEmployee($run, $employee, $start, $end, $row);
            $this->syncRunStatus($run);

            return PayrollEmployee::with(['employee', 'run.period'])->where('payroll_run_id', $run->id)->where('employee_id', $employee->id)->firstOrFail();
        });
    }

    /**
     * $requireAttendance is set by the Recalculate button; automatic refreshes after an
     * attendance / master change keep working while the month is still being marked.
     */
    public function recalculateEmployee(PayrollEmployee $payrollEmployee, bool $requireAttendance = false): PayrollEmployee
    {
        return DB::transaction(function () use ($payrollEmployee, $requireAttendance) {
            $row = $this->lockEditable($payrollEmployee);
            $period = $row->run->period;
            $start = Carbon::parse($period->start_date)->startOfDay();
            $end = Carbon::parse($period->end_date)->startOfDay();
            if ($requireAttendance) {
                $this->assertAttendanceMarked($row->employee, $start, $end);
            }

            if (! $this->calculateEmployee($row->run, $row->employee, $start, $end, $row)) {
                throw ValidationException::withMessages([
                    'salary' => __('messages.payroll.no_salary_master', ['name' => $row->employee->name]),
                ]);
            }

            return $row->fresh('items');
        });
    }

    /**
     * Manual changes HR makes before release (arrears, incentive, extra deduction).
     * They are kept when the salary is recalculated and shown on the payslip.
     */
    public function saveAdjustments(PayrollEmployee $payrollEmployee, array $data): PayrollEmployee
    {
        return DB::transaction(function () use ($payrollEmployee, $data) {
            $row = $this->lockEditable($payrollEmployee);
            $row->load('items');

            PayrollItem::whereIn('id', $row->items->filter(function (PayrollItem $item) {
                return ! empty($item->meta['manual']);
            })->pluck('id'))->delete();
            TableCache::touch('reports');

            $manual = [
                ['amount' => $data['extra_earning'] ?? 0, 'note' => $data['extra_earning_note'] ?? null, 'name' => self::MANUAL_EARNING, 'type' => 'earning', 'treatment' => 'earning'],
                ['amount' => $data['extra_deduction'] ?? 0, 'note' => $data['extra_deduction_note'] ?? null, 'name' => self::MANUAL_DEDUCTION, 'type' => 'deduction', 'treatment' => 'employee_deduction'],
            ];

            foreach ($manual as $entry) {
                // An extra deduction is in whole rupees too.
                $amount = $entry['type'] === 'deduction' ? self::wholeRupees($entry['amount']) : round((float) $entry['amount'], 2);
                if ($amount <= 0) {
                    continue;
                }

                PayrollItem::create([
                    'payroll_employee_id' => $row->id,
                    'component_name' => $entry['name'],
                    'component_type' => $entry['type'],
                    'amount' => $amount,
                    'meta' => [
                        'manual' => true,
                        'note' => $entry['note'] ? trim($entry['note']) : null,
                        'pay_treatment' => $entry['treatment'],
                        'pay_treatment_label' => config('payroll.pay_treatments.' . $entry['treatment']),
                        'entered_by' => optional(auth()->user())->name,
                        'entered_at' => now()->toDateTimeString(),
                    ],
                ]);
            }

            // Arrears attract PF, so the salary is worked out again (the manual lines are kept);
            // without a salary in Salary Master only the totals are brought up to date.
            $period = $row->run->period;
            if (! $row->employee || ! $this->calculateEmployee($row->run, $row->employee, Carbon::parse($period->start_date)->startOfDay(), Carbon::parse($period->end_date)->startOfDay(), $row)) {
                $this->refreshTotals($row);
            }

            return $row->fresh('items');
        });
    }

    /**
     * What this transferred salary would be if it were calculated again now (attendance or
     * salary corrected later). Runs the normal calculation and rolls it back, so nothing changes.
     */
    public function trialCalculation(PayrollEmployee $payrollEmployee): array
    {
        $row = PayrollEmployee::with(['run.period', 'employee'])->findOrFail($payrollEmployee->id);
        $period = $row->run->period;
        $start = Carbon::parse($period->start_date)->startOfDay();
        $end = Carbon::parse($period->end_date)->startOfDay();
        $result = null;

        app(ActivityLogger::class)->withoutLogging(function () use ($row, $start, $end, &$result) {
            DB::beginTransaction();
            try {
                $trial = PayrollEmployee::findOrFail($row->id);
                $result = $this->calculateEmployee($trial->run, $row->employee, $start, $end, $trial)
                    ? ['net_pay' => (float) $trial->fresh()->net_pay, 'payable_days' => (float) $trial->fresh()->payable_days]
                    : ['net_pay' => 0.0, 'payable_days' => 0.0];
            } finally {
                DB::rollBack();
            }
        });
        TableCache::touch('reports');

        return $result;
    }

    /** Recalculates the employee's unreleased salary of this month (if generated) so corrections show at once. */
    public function refreshDraftOf(int $employeeId, string $month): void
    {
        $row = PayrollEmployee::with(['run.period', 'employee'])
            ->where('employee_id', $employeeId)
            ->where('status', '!=', PayrollConstants::PAYROLL_PAID)
            ->whereNull('untransferred_at')
            ->whereHas('run.period', function ($query) use ($month) {
                $query->where('period_key', $month);
            })
            ->first();
        if ($row) {
            $this->recalculateEmployee($row);
        }
    }

    /** Whether the employee's salary of this month (Y-m) is already transferred (an untransferred one counts as paid). */
    public function isTransferred(int $employeeId, string $month): bool
    {
        return PayrollEmployee::where('employee_id', $employeeId)
            ->where(function ($query) {
                $query->where('status', PayrollConstants::PAYROLL_PAID)->orWhereNotNull('untransferred_at');
            })
            ->whereHas('run.period', function ($query) use ($month) {
                $query->where('period_key', $month);
            })
            ->exists();
    }

    private const MANUAL_EARNING = 'Arrears / Incentive';

    /** Key of the month's arrears among the PF wages (added to the PF wage only). */
    private const PF_ARREARS = 'pf_arrears';
    private const MANUAL_DEDUCTION = 'Other Deduction';

    /**
     * Locks the row for this transaction and refuses anything already released. An untransferred salary
     * keeps its amounts: it can only be transferred again ($forTransfer), not changed.
     */
    private function lockEditable(PayrollEmployee $payrollEmployee, bool $forTransfer = false): PayrollEmployee
    {
        $row = PayrollEmployee::with(['run.period', 'employee'])->lockForUpdate()->findOrFail($payrollEmployee->id);

        if ($row->status === PayrollConstants::PAYROLL_PAID) {
            throw ValidationException::withMessages([
                'salary' => __('messages.payroll.locked', ['name' => optional($row->employee)->name]),
            ]);
        }
        if (! $forTransfer && $row->isUntransferred()) {
            throw ValidationException::withMessages([
                'salary' => __('messages.payroll.untransferred_locked', ['name' => optional($row->employee)->name]),
            ]);
        }

        return $row;
    }

    /** The latest run (highest revision) of a month (Y-m), or null. */
    public function latestRunOfMonth(string $month): ?PayrollRun
    {
        return PayrollRun::whereHas('period', function ($query) use ($month) {
            $query->where('period_key', $month);
        })->orderByDesc('revision')->first();
    }

    /** Salaries of a run (only these ids when given), with these relations. */
    public function salariesOfRun(int $runId, ?array $ids = null, array $with = ['employee']): Collection
    {
        return PayrollEmployee::with($with)->where('payroll_run_id', $runId)
            ->when($ids !== null, function ($query) use ($ids) {
                $query->whereIn('id', $ids);
            })
            ->get();
    }

    private function runForMonth(Carbon $month): PayrollRun
    {
        $period = PayrollPeriod::firstOrCreate([
            'period_key' => $month->format('Y-m'),
        ], [
            'start_date' => $month->copy()->startOfMonth(),
            'end_date' => $month->copy()->endOfMonth(),
            'pay_date' => $month->copy()->endOfMonth(),
            'status' => PayrollConstants::PAYROLL_PERIOD_OPEN,
        ]);

        $run = PayrollRun::where('payroll_period_id', $period->id)
            ->orderByDesc('revision')
            ->lockForUpdate()
            ->first();

        return $run ?: PayrollRun::create([
            'payroll_period_id' => $period->id,
            'revision' => ((int) PayrollRun::where('payroll_period_id', $period->id)->max('revision')) + 1,
            'status' => PayrollConstants::PAYROLL_DRAFT,
            'calculated_at' => now(),
        ]);
    }

    private function eligibleEmployeesQuery(Carbon $start, Carbon $end)
    {
        return Employee::employedFrom($start)
            ->whereDate('joining_date', '<=', $end->toDateString())
            ->whereHas('salaryRates', function ($query) use ($start, $end) {
                $query->overlapping($start->toDateString(), $end->toDateString());
            });
    }

    /**
     * Working days with no attendance, per employee id (only employees with such days).
     * Counted from joining (or the 1st) to leaving (or month end, at most yesterday);
     * weekly offs and holidays are not counted.
     */
    public function unmarkedDays(Collection $employees, Carbon $start, Carbon $end): array
    {
        $lastCountedDay = $end->copy()->startOfDay()->min(Carbon::today()->subDay());
        if ($employees->isEmpty() || $lastCountedDay->lt($start)) {
            return [];
        }

        $markedDates = AttendanceEntry::whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('attendance_date', [$start->toDateString(), $lastCountedDay->toDateString()])
            ->get(['employee_id', 'attendance_date'])
            ->groupBy('employee_id')
            ->map(function ($entries) {
                return $entries->map(function ($entry) {
                    return Carbon::parse($entry->attendance_date)->toDateString();
                })->flip();
            });

        $unmarked = [];
        foreach ($employees as $employee) {
            $from = $employee->joining_date && $employee->joining_date->gt($start) ? $employee->joining_date->copy()->startOfDay() : $start->copy();
            $to = $lastCountedDay->copy();
            if ($employee->status === PayrollConstants::EMPLOYEE_SEPARATED && $employee->separation_date && $employee->separation_date->lt($to)) {
                $to = $employee->separation_date->copy()->startOfDay();
            }
            $marked = $markedDates->get($employee->id, collect());
            $weeklyOffDays = \App\Support\WeeklyOff::daysFor($employee);
            $holidayDates = \App\Support\HolidayCalendar::datesFor($employee, $start, $lastCountedDay);
            $count = 0;

            for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
                $key = $date->toDateString();
                if (in_array((int) $date->dayOfWeek, $weeklyOffDays, true) || in_array($key, $holidayDates, true)) {
                    continue;
                }
                if (! $marked->has($key)) {
                    $count++;
                }
            }

            if ($count > 0) {
                $unmarked[$employee->id] = $count;
            }
        }

        return $unmarked;
    }

    /** Salary is worked out only when every working day of the month has attendance. */
    private function assertAttendanceMarked(Employee $employee, Carbon $start, Carbon $end): void
    {
        $days = $this->unmarkedDays(collect([$employee]), $start, $end)[$employee->id] ?? 0;
        if ($days > 0) {
            throw ValidationException::withMessages([
                'salary' => __('messages.payroll.attendance_not_marked', ['name' => $employee->name, 'days' => $days, 'month' => $start->format('F Y')]),
            ]);
        }
    }

    /** Run is "paid" (locked) only when every salary in it is released. */
    private function syncRunStatus(PayrollRun $run): void
    {
        // The month as a whole, whichever category's salaries were just changed.
        [$hasOpen, $hasAny] = \App\Support\CategoryAccess::unlimited(function () use ($run) {
            return [
                PayrollEmployee::where('payroll_run_id', $run->id)->where('status', '!=', PayrollConstants::PAYROLL_PAID)->exists(),
                PayrollEmployee::where('payroll_run_id', $run->id)->exists(),
            ];
        });

        if ($hasAny && ! $hasOpen) {
            $run->update(['status' => PayrollConstants::PAYROLL_PAID, 'locked_at' => $run->locked_at ?: now()]);
        } elseif ($run->status === PayrollConstants::PAYROLL_PAID) {
            $run->update(['status' => PayrollConstants::PAYROLL_DRAFT, 'locked_at' => null]);
        }
    }

    /** Gross, deductions and net always come from the row's items (computed + manual). */
    private function refreshTotals(PayrollEmployee $row): void
    {
        $items = PayrollItem::where('payroll_employee_id', $row->id)->get();
        $earnings = round((float) $items->where('component_type', 'earning')->sum('amount'), 2);
        $grossPay = $earnings > 0 ? $earnings : $row->monthlyGross();
        $deduction = round((float) $items->filter(function (PayrollItem $item) {
            $treatment = $item->meta['pay_treatment'] ?? ($item->component_type === 'deduction' ? 'employee_deduction' : 'company_cost_only');

            return in_array($treatment, ['employee_deduction', 'ctc_deduction'], true);
        })->sum('amount'), 2);

        // Net is paid in whole rupees (50 paise and above up, below down), as in the old payroll;
        // the paise rounded away are kept as round_off (e.g. 14,428.06 -> 14,428.00, round off −0.06).
        $exactNet = max(0, round($grossPay - $deduction, 2));
        $netPay = round($exactNet, 0, PHP_ROUND_HALF_UP);

        $row->update([
            'gross_pay' => $grossPay,
            'total_deductions' => $deduction,
            'net_pay' => $netPay,
            'round_off' => round($netPay - $exactNet, 2),
        ]);
    }

    /** Computes one employee's salary into $row (updated in place) or a new row. */
    private function calculateEmployee(PayrollRun $run, Employee $employee, Carbon $start, Carbon $end, ?PayrollEmployee $row = null): bool
    {
        $salary = $this->salaryForPeriod($employee, $start, $end);
        if (! $salary) {
            return false;
        }
        // A transferred salary worked out again (trial for a correction) keeps the loan EMIs it recovered.
        $wasPaid = $row && (int) $row->status === PayrollConstants::PAYROLL_PAID;

        $gross = round((float) $salary->gross_monthly, 2);
        $basic = round((float) $salary->basic_monthly, 2);
        $da = round((float) $salary->da_monthly, 2);
        $other = round((float) $salary->other_monthly, 2);
        $loanAmount = round((float) $salary->loan_amount_monthly, 2);
        $otherExpense = round((float) $salary->other_expense_monthly, 2);
        $attendanceSummary = $this->payrollPolicy->monthSummary($employee, $start, $end);
        // Keep full precision; rounding per-day first leaves paise behind (e.g. Rs 0.08 for a fully absent month).
        // Salary days are the month's days (calendar basis) or its working days (working basis).
        $salaryDays = (float) ($attendanceSummary['salary_days'] ?? $attendanceSummary['working_days']);
        $perDaySalary = $salaryDays > 0 ? $gross / $salaryDays : 0;
        // Arrears entered by hand (Arrears / Incentive) are part of the PF wage (Basic + DA + arrears).
        $arrears = $row ? round((float) PayrollItem::where('payroll_employee_id', $row->id)->where('component_type', 'earning')->get()
            ->filter(function (PayrollItem $item) {
                return ! empty($item->meta['manual']);
            })->sum('amount'), 2) : 0.0;
        $variables = $this->payrollVariables($employee, $salary, $start, $end, $attendanceSummary, $perDaySalary, $arrears);
        // Formula rules for everyone and the ones for this employee's Employee Category.
        $components = PayrollComponent::shown()->withoutGlobalScope(PayrollComponent::scopeName())->where('is_active', true)->orderBy('sequence')->get()
            ->filter(function (PayrollComponent $component) use ($employee) {
                return $component->appliesToCategory($employee->employee_category_id);
            });
        $items = $components->map(function (PayrollComponent $component) use ($variables, $attendanceSummary) {
            $amount = $component->calculation_type === 'fixed'
                ? (float) $component->amount
                : $this->formulas->evaluate($component->formula, $variables);

            return [
                'name' => $component->name,
                'type' => $component->component_type,
                'pay_treatment' => $component->pay_treatment ?: $this->defaultPayTreatment($component),
                'pay_treatment_label' => optional($component->salaryTreatment)->name,
                'amount' => round($amount, 2),
                'meta' => array_merge($component->meta ?: [], $this->componentMeta($component, $variables, $attendanceSummary)),
            ];
        })->filter(function (array $item) {
            return $item['amount'] > 0;
        })->values();

        $attributes = [
            'rates_snapshot' => $salary->snapshot(),
            'pf_applicable_snapshot' => (bool) $salary->pf_applicable,
            'esic_applicable_snapshot' => (bool) $salary->esic_applicable,
            'income_tax_applicable_snapshot' => (bool) $salary->income_tax_applicable,
            'working_days' => $attendanceSummary['working_days'],
            'payable_days' => $attendanceSummary['payable_days'],
            'lop_days' => $attendanceSummary['unpaid_days'],
            'paid_leave_days' => $attendanceSummary['paid_leave_days'],
            'absent_days' => $attendanceSummary['absent_days'],
            'status' => PayrollConstants::PAYROLL_CALCULATED,
        ];

        if ($row) {
            $row->update($attributes);
            // Replace calculated lines; manual adjustments stay.
            PayrollItem::where('payroll_employee_id', $row->id)
                ->get()
                ->reject(function (PayrollItem $item) {
                    return ! empty($item->meta['manual']);
                })
                ->each(function (PayrollItem $item) {
                    // Calculated lines are rebuilt every time: removed for good, not kept as deleted.
                    $item->forceDelete();
                });
        } else {
            $row = PayrollEmployee::create($attributes + [
                'payroll_run_id' => $run->id,
                'employee_id' => $employee->id,
                'gross_pay' => 0,
                'total_deductions' => 0,
                'net_pay' => 0,
            ]);
        }

        foreach ($items as $item) {
            PayrollItem::create([
                'payroll_employee_id' => $row->id,
                'component_name' => $item['name'],
                'component_type' => $item['type'],
                // Deductions are always in whole rupees (e.g. TDS 1,234.50 -> 1,235). Unpaid days are not a
                // deduction on the payslip (they come off the earned Basic / DA…), so they keep their paise.
                'amount' => $item['pay_treatment'] === 'employee_deduction'
                    && ! in_array($item['name'], [PayrollEmployee::ATTENDANCE_DEDUCTION, PayrollEmployee::BEFORE_JOINING], true)
                    ? self::wholeRupees($item['amount']) : $item['amount'],
                'meta' => array_merge($item['meta'], [
                    'pay_treatment' => $item['pay_treatment'],
                    'pay_treatment_label' => $item['pay_treatment_label'] ?? config('payroll.pay_treatments.' . $item['pay_treatment'], ucfirst(str_replace('_', ' ', $item['pay_treatment']))),
                ]),
            ]);
        }

        $this->addAdjustmentItems($row, $employee->id, $start->format('Y-m'));
        $this->addLoanItems($row, $employee->id, $start->format('Y-m'), $wasPaid);
        $this->refreshTotals($row);

        return true;
    }

    /** Corrections of earlier transferred salaries that are settled in this month (extra pay / recovery). */
    private function addAdjustmentItems(PayrollEmployee $row, int $employeeId, string $month): void
    {
        $adjustments = SalaryAdjustment::where('employee_id', $employeeId)->where('apply_month', $month)->orderBy('id')->get();
        foreach ($adjustments as $adjustment) {
            $extra = $adjustment->amount >= 0;
            $treatment = $extra ? 'earning' : 'employee_deduction';
            PayrollItem::create([
                'payroll_employee_id' => $row->id,
                'component_name' => $adjustment->itemName(),
                'component_type' => $extra ? 'earning' : 'deduction',
                'amount' => $extra ? round(abs($adjustment->amount), 2) : self::wholeRupees(abs($adjustment->amount)),
                'meta' => [
                    'adjustment_id' => $adjustment->id,
                    'from_month' => $adjustment->from_month,
                    'note' => $adjustment->reason,
                    'pay_treatment' => $treatment,
                    'pay_treatment_label' => config('payroll.pay_treatments.' . $treatment),
                ],
            ]);
            if ((int) $adjustment->payroll_employee_id !== (int) $row->id) {
                $adjustment->payroll_employee_id = $row->id;
                $adjustment->saveQuietly();
            }
        }
    }

    /**
     * Loan / advance EMIs of this month: each active loan that has started recovers its EMI
     * (or the smaller balance left), in whole rupees. A month already recovered in a transferred
     * salary is not recovered again, and a transferred salary worked out again keeps its EMIs.
     */
    private function addLoanItems(PayrollEmployee $row, int $employeeId, string $month, bool $wasPaid): void
    {
        $loans = EmployeeLoan::with('recoveries.payrollEmployee')->where('employee_id', $employeeId)->orderBy('start_month')->orderBy('id')->get();
        foreach ($loans as $loan) {
            $existing = $loan->recoveries->firstWhere('month', $month);
            if ($wasPaid) {
                if ($existing && (int) $existing->payroll_employee_id === (int) $row->id) {
                    $this->createLoanItem($row, $loan, (float) $existing->amount);
                }
                continue;
            }
            if ($existing && (int) $existing->payroll_employee_id !== (int) $row->id
                && (int) optional($existing->payrollEmployee)->status === PayrollConstants::PAYROLL_PAID) {
                continue;
            }
            if ($existing) {
                $existing->delete();
            }
            if (! $loan->recoversIn($month)) {
                continue;
            }

            $amount = min(self::wholeRupees($loan->emi_amount), round((float) $loan->amount - $loan->recovered($month), 2));
            if ($amount <= 0) {
                continue;
            }
            EmployeeLoanRecovery::create(['employee_loan_id' => $loan->id, 'payroll_employee_id' => $row->id, 'month' => $month, 'amount' => $amount]);
            $this->createLoanItem($row, $loan, $amount);
        }
    }

    private function createLoanItem(PayrollEmployee $row, EmployeeLoan $loan, float $amount): void
    {
        PayrollItem::create([
            'payroll_employee_id' => $row->id,
            'component_name' => $loan->itemName(),
            'component_type' => 'deduction',
            'amount' => $amount,
            'meta' => [
                'loan_id' => $loan->id,
                'loan_amount' => (float) $loan->amount,
                'balance_after' => max(0, round((float) $loan->amount - (float) $loan->recoveries()->sum('amount'), 2)),
                'note' => $loan->remarks,
                'pay_treatment' => 'employee_deduction',
                'pay_treatment_label' => config('payroll.pay_treatments.employee_deduction'),
            ],
        ]);
    }

    private function salaryForPeriod(Employee $employee, Carbon $start, Carbon $end): ?SalaryStructure
    {
        return SalaryStructure::forPeriod($employee, $start, $end);
    }

    private function payrollVariables(Employee $employee, SalaryStructure $salary, Carbon $periodStart, Carbon $periodEnd, array $attendanceSummary, float $perDaySalary, float $arrears = 0.0): array
    {
        $gross = round((float) $salary->gross_monthly, 2);
        $basic = round((float) $salary->basic_monthly, 2);
        $da = round((float) $salary->da_monthly, 2);
        $other = round((float) $salary->other_monthly, 2);
        $loanAmount = round((float) $salary->loan_amount_monthly, 2);
        $otherExpense = round((float) $salary->other_expense_monthly, 2);
        // PF is charged on earned wages: days before joining and unpaid days do not attract PF.
        $salaryDays = (float) ($attendanceSummary['salary_days'] ?? $attendanceSummary['working_days'] ?? 0);
        $earnedRatio = $salaryDays > 0 ? min(1, max(0, (float) $attendanceSummary['payable_days'] / $salaryDays)) : 0.0;
        $pfGross = round($gross * $earnedRatio, 2);
        $pfBasic = round($basic * $earnedRatio, 2);
        $pfDa = round($da * $earnedRatio, 2);
        $fullWages = $salary->wageParts();
        // Leave Pay Rule of the month: a paid leave day is paid at its parts (e.g. Basic + DA) ÷ its days (e.g. 26)
        // instead of ÷ salary days. Without a rule a leave day is paid like any other day; so too when the
        // employee's category has "Leave on Leave Pay Rule" unticked (leave on the month's days).
        $leaveRule = $employee->categoryAllows('leave_pay_rule') ? LeavePayRule::forMonth($periodStart, $periodEnd) : null;
        $leaveDayBasis = $leaveRule && $leaveRule->day_basis > 0 ? (float) $leaveRule->day_basis : $salaryDays;
        $leaveParts = $leaveRule ? (optional($leaveRule->wageBasis)->parts ?: ['basic', 'da']) : [];
        $leavePayWage = $leaveParts ? $this->ruleWage(['wage_parts' => $leaveParts], $fullWages) : 0.0;
        $leaveExtraRatio = $leaveParts && $salaryDays > 0 && $leaveDayBasis > 0
            ? max(0, (float) $attendanceSummary['paid_leave_days'] * (1 / $leaveDayBasis - 1 / $salaryDays))
            : 0.0;
        $leaveOnAll = (bool) array_intersect($leaveParts, ['gross', 'ctc']);
        // PF is worked on the earned part only, with the extra leave-day pay on the leave rule's parts.
        $pfWages = [];
        foreach ($fullWages as $part => $amount) {
            if (in_array($part, ['gross', 'ctc'], true)) {
                $extra = $leavePayWage * $leaveExtraRatio;
            } else {
                $extra = $leaveOnAll || in_array($part, $leaveParts, true) ? $amount * $leaveExtraRatio : 0.0;
            }
            $pfWages[$part] = round($amount * $earnedRatio + $extra, 2);
        }
        // Arrears of the month are added to the PF wage, whatever the wage basis (then the ceiling applies).
        $pfWages[self::PF_ARREARS] = $arrears;
        $pfSegments = $this->statutoryAmountSegments('pf', $periodStart, $periodEnd, $pfWages, (bool) $salary->pf_applicable, 1.0, $salary->pf_rule_id ? StatutoryPayrollRule::with('wageBasis')->find($salary->pf_rule_id) : null);
        // ESIC eligibility is checked on the full monthly wage; the amount is charged on earned wages.
        // Above the limit, ESIC still goes on until its contribution period ends if the period began within it.
        $esicNow = $this->activeEsicRule($periodStart);
        $esicStays = (bool) $salary->esic_applicable && ! $this->ruleAllowsWage($esicNow, $this->ruleWage($esicNow, $fullWages))
            && SalaryStructure::esicStaysCovered($employee, $periodStart, $this->ruleParts($esicNow), (float) $esicNow['wage_ceiling']);
        $esicSegments = $this->statutoryAmountSegments('esic', $periodStart, $periodEnd, $fullWages, (bool) $salary->esic_applicable, $earnedRatio, null, $pfWages, $esicStays);
        $pfRule = $pfSegments['last_rule'];
        $esic = $esicSegments['last_rule'];
        $pfRuleWage = $this->ruleWage($pfRule, $pfWages) + $arrears;
        $esicRuleWage = $this->ruleWage($esic, $fullWages);
        $esicEligible = (bool) $salary->esic_applicable && ($esicStays || $this->ruleAllowsWage($esic, $esicRuleWage));
        $bonus = config('payroll.payroll_rules.bonus');
        $fixedTds = round((float) $salary->tds_monthly, 2);
        $tax = $fixedTds > 0 ? [
            // Fixed monthly TDS entered in Salary Master: used as is instead of the slab calculation.
            'regime' => 'fixed',
            'annual_taxable' => 0,
            'annual_tax' => round($fixedTds * 12, 2),
            'monthly_tax' => $fixedTds,
        ] : ($salary->income_tax_applicable ? $this->monthlyTax($gross) : [
            'regime' => config('payroll.payroll_rules.tax.default_regime'),
            'annual_taxable' => 0,
            'annual_tax' => 0,
            'monthly_tax' => 0,
        ]);
        $professionalTax = $this->professionalTax($employee, $periodStart, $periodEnd, (float) ($pfWages['gross'] ?? $pfGross));

        return $salary->variables() + [
            'pf_rule' => $pfRule['code'],
            'esic_rule' => $esic['code'],
            'gross' => $gross,
            'basic' => $basic,
            'da' => $da,
            'other' => $other,
            'hra' => $da,
            'allowance' => $other,
            'loan_amount' => $loanAmount,
            'other_expense' => $otherExpense,
            'fixed_deduction' => $loanAmount,
            'pf_wage' => $this->cappedWage($pfRule, $pfRuleWage),
            'pf_basic_ceiling' => (float) ($pfRule['wage_ceiling'] ?? 0),
            'employee_pf_rate' => $salary->pf_applicable ? (float) $pfRule['employee_rate'] : 0.0,
            'employer_pf_rate' => $salary->pf_applicable ? (float) $pfRule['employer_rate'] : 0.0,
            'employer_pension_rate' => $salary->pf_applicable ? (float) $pfRule['pension_rate'] : 0.0,
            'employee_pf_amount' => $pfSegments['employee_amount'],
            'employer_pf_amount' => $pfSegments['employer_amount'],
            'employer_pension_amount' => $pfSegments['pension_amount'],
            'pf_segments' => $pfSegments['segments'],
            'pf_applicable' => $salary->pf_applicable ? 1.0 : 0.0,
            'income_tax_applicable' => $salary->income_tax_applicable ? 1.0 : 0.0,
            'esic_gross_ceiling' => (float) ($esic['wage_ceiling'] ?? 0),
            'esic_wage' => $esicRuleWage,
            'esic_applicable' => $esicEligible ? 1.0 : 0.0,
            'esic_employee_rate' => $esicEligible ? (float) $esic['employee_rate'] : 0.0,
            'esic_employer_rate' => $esicEligible ? (float) $esic['employer_rate'] : 0.0,
            'employee_esic_amount' => $esicSegments['employee_amount'],
            'employer_esic_amount' => $esicSegments['employer_amount'],
            'esic_segments' => $esicSegments['segments'],
            'gratuity_rate' => (float) config('payroll.payroll_rules.gratuity.basic_rate'),
            'bonus_gross_ceiling' => (float) $bonus['gross_eligibility_ceiling'],
            'bonus_wage_ceiling' => (float) $bonus['wage_ceiling'],
            'bonus_rate' => (float) $bonus['rate'],
            'tax_regime' => $tax['regime'],
            'annual_taxable' => $tax['annual_taxable'],
            'annual_tax' => $tax['annual_tax'],
            'monthly_tax' => $tax['monthly_tax'],
            'professional_tax' => $professionalTax['amount'],
            'pt_state' => $professionalTax['state'],
            'pt_wage' => $professionalTax['wage'],
            'pt_slab' => $professionalTax['slab'],
            'calendar_days' => (float) $attendanceSummary['calendar_days'],
            'weekly_off_days' => (float) $attendanceSummary['weekly_off_days'],
            'holiday_days' => (float) $attendanceSummary['holiday_days'],
            'working_days' => (float) $attendanceSummary['working_days'],
            'salary_days' => $salaryDays,
            'salary_start_date' => $attendanceSummary['salary_start_date'],
            'pre_joining_unpaid_days' => (float) $attendanceSummary['pre_joining_unpaid_days'],
            'pre_joining_weekly_off_days' => (float) $attendanceSummary['pre_joining_weekly_off_days'],
            'pre_joining_holiday_days' => (float) $attendanceSummary['pre_joining_holiday_days'],
            'paid_leave_days' => (float) $attendanceSummary['paid_leave_days'],
            'unpaid_leave_days' => (float) $attendanceSummary['unpaid_leave_days'],
            'absent_days' => (float) $attendanceSummary['absent_days'],
            'half_days' => (float) $attendanceSummary['half_days'],
            'unpaid_attendance_days' => (float) $attendanceSummary['unpaid_attendance_days'],
            'unpaid_days' => (float) $attendanceSummary['unpaid_days'],
            'payable_days' => (float) $attendanceSummary['payable_days'],
            'days_present' => (float) $attendanceSummary['payable_days'],
            'per_day_salary' => $perDaySalary,
            // Leave Pay Rule: days a paid leave day is paid on (e.g. 26) and the salary parts it applies to.
            'leave_day_basis' => $leaveDayBasis,
            'leave_pay_wage' => $leavePayWage,
            'leave_pay_parts' => $leaveParts,
            'earned_ratio' => round($earnedRatio, 6),
            'earned_basic' => $pfWages['basic'] ?? $pfBasic,
            'earned_da' => $pfWages['da'] ?? $pfDa,
            'earned_gross' => $pfWages['gross'] ?? $pfGross,
        ];
    }

    /**
     * Professional Tax: the slab of the work state (or the present address state) that the
     * earned gross falls in. No state, or a state without slabs (e.g. Uttar Pradesh), means no PT.
     */
    private function professionalTax(Employee $employee, Carbon $periodStart, Carbon $periodEnd, float $wage): array
    {
        $state = $employee->work_state ?: $employee->present_state;
        $slab = $state && $employee->pt_applicable !== false
            ? ProfessionalTaxSlab::slabFor(ProfessionalTaxSlab::forMonth($state, $periodStart, $periodEnd), $employee->gender, $wage)
            : null;

        return [
            'amount' => $slab ? $slab->amountFor($periodStart) : 0.0,
            'state' => $state,
            'wage' => round($wage, 2),
            'slab' => $slab ? $slab->rangeLabel() : null,
        ];
    }

    private function componentMeta(PayrollComponent $component, array $variables, array $attendanceSummary): array
    {
        $meta = [
            'formula' => $component->calculation_type === 'fixed' ? null : $component->formula,
            'pay_treatment' => $component->pay_treatment ?: $this->defaultPayTreatment($component),
        ];

        if (strpos($component->code, 'pf') !== false || strpos($component->code, 'pension') !== false) {
            $meta['rule'] = $variables['pf_rule'];
            $meta['basic_ceiling'] = $variables['pf_basic_ceiling'];
            $meta['pf_wage'] = $variables['pf_wage'];
            $meta['pf_applicable'] = (bool) $variables['pf_applicable'];
            $meta['segments'] = $variables['pf_segments'];
        }

        if (strpos($component->code, 'esic') !== false) {
            $meta['rule'] = $variables['esic_rule'];
            $meta['gross_ceiling'] = $variables['esic_gross_ceiling'];
            $meta['wage'] = $variables['esic_wage'];
            $meta['eligible'] = (bool) $variables['esic_applicable'];
            $meta['segments'] = $variables['esic_segments'];
        }

        if ($component->code === 'professional_tax') {
            $meta['state'] = $variables['pt_state'];
            $meta['wage'] = $variables['pt_wage'];
            $meta['slab'] = $variables['pt_slab'];
        } elseif (strpos($component->code, 'tax') !== false || strpos($component->code, 'tds') !== false) {
            $meta['regime'] = $variables['tax_regime'];
            $meta['annual_taxable'] = $variables['annual_taxable'];
            $meta['annual_tax'] = $variables['annual_tax'];
            $meta['income_tax_applicable'] = (bool) $variables['income_tax_applicable'];
        }

        // Leave pay line: the salary parts it was paid on (the payslip spreads it over them).
        if (strpos((string) $component->formula, 'leave_pay_wage') !== false) {
            $meta['leave_parts'] = $variables['leave_pay_parts'];
        }

        if (in_array($component->code, ['leave_attendance_deduction', 'before_joining_deduction'], true)) {
            $meta = array_merge($meta, [
                'calendar_days' => $attendanceSummary['calendar_days'],
                'weekly_off_days' => $attendanceSummary['weekly_off_days'],
                'holiday_days' => $attendanceSummary['holiday_days'],
                'working_days' => $attendanceSummary['working_days'],
                'salary_days' => $attendanceSummary['salary_days'] ?? $attendanceSummary['working_days'],
                'day_basis' => $attendanceSummary['day_basis'] ?? 'working',
                'salary_start_date' => $attendanceSummary['salary_start_date'],
                'pre_joining_unpaid_days' => $attendanceSummary['pre_joining_unpaid_days'],
                'pre_joining_weekly_off_days' => $attendanceSummary['pre_joining_weekly_off_days'],
                'pre_joining_holiday_days' => $attendanceSummary['pre_joining_holiday_days'],
                'paid_leave_days' => $attendanceSummary['paid_leave_days'],
                'unpaid_leave_days' => $attendanceSummary['unpaid_leave_days'],
                'absent_days' => $attendanceSummary['absent_days'],
                'half_days' => $attendanceSummary['half_days'],
                'unpaid_attendance_days' => $attendanceSummary['unpaid_attendance_days'],
                'unpaid_days' => $attendanceSummary['unpaid_days'],
                'payable_days' => $attendanceSummary['payable_days'],
                'per_day_salary' => round($variables['per_day_salary'], 2),
                'deduction_basis' => __('messages.payroll.basis_' . ($attendanceSummary['day_basis'] ?? 'working') . '_' . ($component->code === 'before_joining_deduction' ? 'joining' : 'absent'), [
                    'days' => $attendanceSummary['salary_days'] ?? $attendanceSummary['working_days'],
                ]),
                'daily_attendance' => $attendanceSummary['daily_attendance'],
            ]);
        }

        return $meta;
    }

    private function defaultPayTreatment(PayrollComponent $component): string
    {
        if ($component->component_type === 'earning') {
            return 'earning';
        }

        if ($component->component_type === 'deduction') {
            return 'employee_deduction';
        }

        return 'company_cost_only';
    }

    private function activePfRule(Carbon $periodStart): array
    {
        $rule = $this->activeStatutoryRule('pf', $periodStart);

        if ($rule) {
            return $this->ruleArray($rule);
        }

        $rules = config('payroll.payroll_rules.pf_rules');
        $current = $rules['current'];
        $effectiveFrom = Carbon::createFromFormat('Y-m', $current['effective_from'])->startOfMonth();

        if ($periodStart->gte($effectiveFrom)) {
            return [
                'code' => 'current',
                'wage_basis' => 'basic_da',
                'wage_ceiling' => (float) $current['basic_ceiling'],
                'employee_rate' => (float) $current['employee_rate'],
                'employer_rate' => (float) $current['employer_pf_rate'],
                'pension_rate' => (float) $current['employer_pension_rate'],
            ];
        }

        return [
            'code' => 'old',
            'wage_basis' => 'basic_da',
            'wage_ceiling' => (float) $rules['old']['basic_ceiling'],
            'employee_rate' => (float) $rules['old']['employee_rate'],
            'employer_rate' => (float) $rules['old']['employer_pf_rate'],
            'pension_rate' => (float) $rules['old']['employer_pension_rate'],
        ];
    }

    private function activeEsicRule(Carbon $periodStart): array
    {
        $rule = $this->activeStatutoryRule('esic', $periodStart);

        if ($rule) {
            return [
                'code' => 'master-' . $rule->id,
                'wage_basis' => $rule->wage_basis,
                'wage_parts' => optional($rule->wageBasis)->parts,
                'wage_ceiling' => (float) $rule->wage_ceiling,
                'employee_rate' => (float) $rule->employee_rate,
                'employer_rate' => (float) $rule->employer_rate,
                'pension_rate' => 0.0,
            ];
        }

        $esic = config('payroll.payroll_rules.esic');

        return [
            'code' => 'config',
            'wage_basis' => 'gross',
            'wage_ceiling' => (float) $esic['gross_ceiling'],
            'employee_rate' => (float) $esic['employee_rate'],
            'employer_rate' => (float) $esic['employer_rate'],
            'pension_rate' => 0.0,
        ];
    }

    /** $wages: salary parts (gross, basic, da, other, ctc, head_…) the rule's wage basis adds up. */
    /**
     * $wages: full monthly wages (ESIC eligibility). $earnedWages: what the amount is worked on
     * (earned in the month, leave-day pay included); without it, $wages × $earnedRatio.
     */
    private function statutoryAmountSegments(string $type, Carbon $periodStart, Carbon $periodEnd, array $wages, bool $enabled, float $earnedRatio = 1.0, ?StatutoryPayrollRule $fixedRule = null, ?array $earnedWages = null, bool $staysCovered = false): array
    {
        $calendarDays = max(1, $periodStart->diffInDays($periodEnd) + 1);
        // A PF type chosen on the employee (e.g. "up to 25,000") follows the dated rules of the same
        // kind in Statutory Rules: if the ceiling changes mid-month (15,000 till 16 Sep, 25,000 from
        // 17 Sep) the month is split by days. Without such rules the chosen one covers the month.
        $rules = $fixedRule ? $this->ruleFamilyForPeriod($fixedRule, $periodStart, $periodEnd) : $this->statutoryRulesForPeriod($type, $periodStart, $periodEnd);
        $fixedFallback = $fixedRule && $rules->isNotEmpty() ? $fixedRule : null;
        if ($fixedFallback) {
            $fixedRule = null;
        }
        $segments = [];
        $employeeAmount = 0.0;
        $employerAmount = 0.0;
        $pensionAmount = 0.0;
        $cursor = $periodStart->copy();
        $lastRule = $fixedRule ? $this->ruleArray($fixedRule) : ($type === 'pf' ? $this->activePfRule($periodStart) : $this->activeEsicRule($periodStart));

        while ($cursor->lte($periodEnd)) {
            $rule = $fixedRule ? $this->ruleArray($fixedRule) : $this->ruleForDateFromSet($type, $cursor, $rules, $fixedFallback);
            $nextBoundary = $fixedRule ? null : $this->nextRuleBoundary($cursor, $periodEnd, $rules);
            $segmentEnd = $nextBoundary ? $nextBoundary->copy()->subDay() : $periodEnd->copy();

            if ($segmentEnd->lt($cursor)) {
                $segmentEnd = $cursor->copy();
            }

            $days = $cursor->diffInDays($segmentEnd) + 1;
            $ratio = $days / $calendarDays;
            $wage = $this->ruleWage($rule, $wages) + ($type === 'pf' ? (float) ($wages[self::PF_ARREARS] ?? 0) : 0.0);
            $eligible = $enabled && ($type === 'pf' || $staysCovered || $this->ruleAllowsWage($rule, $wage));
            $cappedWage = $type === 'pf' ? $this->cappedWage($rule, $wage)
                : round($earnedWages !== null ? $this->ruleWage($rule, $earnedWages) : $wage * $earnedRatio, 2);
            $segmentEmployee = $eligible ? round($cappedWage * (float) $rule['employee_rate'] * $ratio, 2) : 0.0;
            $segmentEmployer = $eligible ? round($cappedWage * (float) $rule['employer_rate'] * $ratio, 2) : 0.0;
            $segmentPension = $eligible ? round($cappedWage * (float) $rule['pension_rate'] * $ratio, 2) : 0.0;

            $employeeAmount += $segmentEmployee;
            $employerAmount += $segmentEmployer;
            $pensionAmount += $segmentPension;
            $lastRule = $rule;

            $segments[] = [
                'from' => $cursor->toDateString(),
                'to' => $segmentEnd->toDateString(),
                'days' => $days,
                'rule' => $rule['code'],
                'wage_basis' => $rule['wage_basis'],
                'wage' => round($wage, 2),
                'capped_wage' => round($cappedWage, 2),
                'ceiling' => (float) ($rule['wage_ceiling'] ?? 0),
                'employee_rate' => (float) $rule['employee_rate'],
                'employer_rate' => (float) $rule['employer_rate'],
                'pension_rate' => (float) $rule['pension_rate'],
                'employee_amount' => $segmentEmployee,
                'employer_amount' => $segmentEmployer,
                'pension_amount' => $segmentPension,
                'eligible' => $eligible,
            ];

            $cursor = $segmentEnd->copy()->addDay();
        }

        // Contributions are in whole rupees. ESIC is rounded up to the next rupee (e.g. 90.17 -> 91);
        // PF (employee, employer and pension) to the nearest rupee, 50 paise and above up (1,442.65 -> 1,443).
        if ($type === 'esic') {
            $employeeAmount = ceil(round($employeeAmount, 2));
            $employerAmount = ceil(round($employerAmount, 2));
        } else {
            $employeeAmount = self::wholeRupees($employeeAmount);
            $employerAmount = self::wholeRupees($employerAmount);
            $pensionAmount = self::wholeRupees($pensionAmount);
        }

        return [
            'employee_amount' => round($employeeAmount, 2),
            'employer_amount' => round($employerAmount, 2),
            'pension_amount' => round($pensionAmount, 2),
            'segments' => $segments,
            'last_rule' => $lastRule,
        ];
    }

    /**
     * Nearest whole rupee, 50 paise and above up (deductions are always in whole rupees).
     *
     * @param  float|int|string|null  $amount
     */
    public static function wholeRupees($amount): float
    {
        return (float) round(round((float) $amount, 2), 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Active rules of the same kind as the chosen one (same type and wage basis, both with or both
     * without a wage ceiling) that cover any day of the period, oldest first.
     */
    private function ruleFamilyForPeriod(StatutoryPayrollRule $chosen, Carbon $periodStart, Carbon $periodEnd): Collection
    {
        return StatutoryPayrollRule::with('wageBasis')
            ->where('rule_type', $chosen->rule_type)
            ->where('status', PayrollConstants::STATUS_ACTIVE)
            ->where('wage_basis_id', $chosen->wage_basis_id)
            ->when((float) $chosen->wage_ceiling > 0, function ($query) {
                $query->where('wage_ceiling', '>', 0);
            }, function ($query) {
                $query->where(function ($none) {
                    $none->whereNull('wage_ceiling')->orWhere('wage_ceiling', '<=', 0);
                });
            })
            ->whereDate('effective_from', '<=', $periodEnd->toDateString())
            ->where(function ($query) use ($periodStart) {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $periodStart->toDateString());
            })
            ->orderBy('effective_from')
            ->get();
    }

    private function statutoryRulesForPeriod(string $type, Carbon $periodStart, Carbon $periodEnd): Collection
    {
        $rules = StatutoryPayrollRule::where('rule_type', $type)
            ->where('status', PayrollConstants::STATUS_ACTIVE)
            ->whereDate('effective_from', '<=', $periodEnd->toDateString())
            ->where(function ($query) use ($periodStart) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $periodStart->toDateString());
            })
            ->orderBy('effective_from')
            ->get();

        if ($rules->isNotEmpty()) {
            return $rules;
        }

        return collect();
    }

    /**
     * $fallback = the PF type chosen on the employee: used on the days it covers itself; on other
     * days the rule of the same kind for that date (e.g. the older 15,000 ceiling before a new one).
     */
    private function ruleForDateFromSet(string $type, Carbon $date, Collection $rules, ?StatutoryPayrollRule $fallback = null): array
    {
        if ($fallback && $fallback->effective_from->lte($date) && (! $fallback->effective_to || $fallback->effective_to->gte($date))) {
            return $this->ruleArray($fallback);
        }
        $rule = $rules->filter(function (StatutoryPayrollRule $rule) use ($date) {
                return $rule->effective_from->lte($date)
                    && (! $rule->effective_to || $rule->effective_to->gte($date));
            })
            ->sortByDesc('effective_from')
            ->first();

        if ($rule) {
            return $this->ruleArray($rule);
        }
        if ($fallback) {
            return $this->ruleArray($fallback);
        }

        return $type === 'pf' ? $this->activePfRule($date) : $this->activeEsicRule($date);
    }

    private function ruleArray(StatutoryPayrollRule $rule): array
    {
        return [
            'code' => 'master-' . $rule->id,
            'wage_basis' => $rule->wage_basis,
            'wage_parts' => optional($rule->wageBasis)->parts,
            'wage_ceiling' => (float) $rule->wage_ceiling,
            'employee_rate' => (float) $rule->employee_rate,
            'employer_rate' => (float) $rule->employer_rate,
            'pension_rate' => (float) $rule->pension_rate,
        ];
    }

    private function nextRuleBoundary(Carbon $cursor, Carbon $periodEnd, Collection $rules): ?Carbon
    {
        return $rules->map(function (StatutoryPayrollRule $rule) {
                return $rule->effective_from->copy();
            })
            ->filter(function (Carbon $date) use ($cursor, $periodEnd) {
                return $date->gt($cursor) && $date->lte($periodEnd);
            })
            ->sort()
            ->first();
    }

    private function activeStatutoryRule(string $type, Carbon $periodStart): ?StatutoryPayrollRule
    {
        return StatutoryPayrollRule::where('rule_type', $type)
            ->where('status', PayrollConstants::STATUS_ACTIVE)
            ->whereDate('effective_from', '<=', $periodStart->toDateString())
            ->where(function ($query) use ($periodStart) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $periodStart->toDateString());
            })
            ->orderByDesc('effective_from')
            ->first();
    }

    /**
     * Wage a PF / ESIC rule is worked on: the parts of its wage basis added up
     * (e.g. Basic + DA, or Basic + DA + Special Allowance). Gross and CTC are whole totals.
     */
    private function ruleWage(array $rule, array $wages): float
    {
        $parts = $this->ruleParts($rule);
        if (in_array('ctc', $parts, true)) {
            return (float) (($wages['ctc'] ?? 0) ?: ($wages['gross'] ?? 0));
        }
        if (in_array('gross', $parts, true)) {
            return (float) ($wages['gross'] ?? 0);
        }

        return round(array_sum(array_map(function ($part) use ($wages) {
            return (float) ($wages[$part] ?? 0);
        }, $parts)), 2);
    }

    private function ruleParts(array $rule): array
    {
        return $rule['wage_parts'] ?? (\App\Models\WageBasis::BUILT_IN[$rule['wage_basis'] ?? 'gross'] ?? ['gross']);
    }

    private function cappedWage(array $rule, float $wage): float
    {
        $ceiling = (float) ($rule['wage_ceiling'] ?? 0);

        return $ceiling > 0 ? min($wage, $ceiling) : $wage;
    }

    private function ruleAllowsWage(array $rule, float $wage): bool
    {
        $ceiling = (float) ($rule['wage_ceiling'] ?? 0);

        return $ceiling <= 0 || $wage <= $ceiling;
    }

    private function monthlyTax(float $gross): array
    {
        $taxConfig = config('payroll.payroll_rules.tax');
        $regime = $taxConfig['default_regime'];
        $rules = $taxConfig['regimes'][$regime];
        $annualTaxable = max(0, ($gross * 12) - (float) $rules['standard_deduction']);
        $slabTax = $this->taxFromSlabs($annualTaxable, $rules['slabs']);

        // Section 87A: no tax up to the rebate limit; just above it, tax never exceeds
        // the income above the limit (marginal relief).
        $limit = (float) $rules['rebate_income_limit'];
        if ($annualTaxable <= $limit) {
            $slabTax = max(0, $slabTax - (float) $rules['rebate_max']);
        } elseif (! empty($rules['marginal_relief'])) {
            $slabTax = min($slabTax, $annualTaxable - $limit);
        }
        $annualTax = $slabTax * (1 + (float) $taxConfig['cess_rate']);

        return [
            'regime' => $regime,
            'annual_taxable' => round($annualTaxable, 2),
            'annual_tax' => round($annualTax, 2),
            'monthly_tax' => round($annualTax / 12, 2),
        ];
    }

    private function taxFromSlabs(float $amount, array $slabs): float
    {
        $tax = 0.0;
        $previousLimit = 0.0;

        foreach ($slabs as $slab) {
            $limit = $slab['upto'];
            $taxableInSlab = $limit === null
                ? max(0, $amount - $previousLimit)
                : max(0, min($amount, (float) $limit) - $previousLimit);

            $tax += $taxableInSlab * (float) $slab['rate'];

            if ($limit === null || $amount <= (float) $limit) {
                break;
            }

            $previousLimit = (float) $limit;
        }

        return $tax;
    }
}
