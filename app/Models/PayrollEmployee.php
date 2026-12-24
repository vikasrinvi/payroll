<?php

namespace App\Models;

use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class PayrollEmployee extends Model
{
    use \App\Models\Concerns\HasAuditTrail, \App\Models\Concerns\BelongsToEmployeeCategory;

    /**
     * On transfer the payslip is frozen as it is now. An untransferred salary keeps that payslip (and its
     * amounts) as paid, also when transferred again; any other salary taken off transfer is built fresh.
     */
    protected static function booted()
    {
        static::saving(function (self $row) {
            if (! $row->isDirty('status')) {
                return;
            }
            $kept = $row->untransferred_at !== null && is_array($row->payslip_snapshot);
            if ((int) $row->status === \App\Support\PayrollConstants::PAYROLL_PAID) {
                $row->payslip_snapshot = $kept ? $row->payslip_snapshot : \App\Support\PayslipData::build($row);
            } elseif (! $kept) {
                $row->payslip_snapshot = null;
            }
        });
    }

    /** Transferred, then taken back (Untransfer) and not transferred again: its amounts stay as paid. */
    /** In the Salary Register a row is a generated salary (this) or an employee not generated yet (Employee). */
    public function getIsSalaryRowAttribute(): bool
    {
        return true;
    }

    public function isUntransferred(): bool
    {
        return $this->untransferred_at !== null && (int) $this->status !== \App\Support\PayrollConstants::PAYROLL_PAID;
    }

    /** Transferred, or untransferred: nothing recalculates it (corrections go to a later month). */
    public function keepsPaidAmounts(): bool
    {
        return (int) $this->status === \App\Support\PayrollConstants::PAYROLL_PAID || $this->isUntransferred();
    }

    protected $fillable = [
        'payroll_run_id',
        'employee_id',
        'rates_snapshot',
        'pf_applicable_snapshot',
        'esic_applicable_snapshot',
        'income_tax_applicable_snapshot',
        'working_days',
        'payable_days',
        'lop_days',
        'paid_leave_days',
        'absent_days',
        'gross_pay',
        'total_deductions',
        'net_pay',
        'round_off',
        'status',
        'settled_at',
        'untransferred_at',
        'untransferred_by',
        'payslip_snapshot',
    ];

    protected $casts = [
        'status' => 'integer',
        'gross_pay' => 'decimal:2',
        'rates_snapshot' => 'array',
        'payslip_snapshot' => 'array',
        'pf_applicable_snapshot' => 'boolean',
        'esic_applicable_snapshot' => 'boolean',
        'income_tax_applicable_snapshot' => 'boolean',
        'total_deductions' => 'decimal:2',
        'net_pay' => 'decimal:2',
        'round_off' => 'decimal:2',
        'settled_at' => 'datetime',
        'untransferred_at' => 'datetime',
        'working_days' => 'float',
        'payable_days' => 'float',
        'lop_days' => 'float',
        'paid_leave_days' => 'float',
        'absent_days' => 'float',
    ];

    public function run()
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function items()
    {
        return $this->hasMany(PayrollItem::class);
    }

    /** Monthly rate of a salary head (code) the month was worked on. */
    public function monthlyRate(string $code): float
    {
        return round((float) ($this->rates_snapshot[$code] ?? 0), 2);
    }

    /** Monthly gross of the month (never stored): the total of its Add heads. */
    public function monthlyGross(): float
    {
        $heads = SalaryHead::withTrashed()->get()->keyBy('code');

        return round(collect($this->rates_snapshot ?: [])->filter(function ($amount, $code) use ($heads) {
            return optional($heads->get($code))->isAdd();
        })->sum(), 2);
    }

    public const BEFORE_JOINING = 'Before Joining Days (Not Payable)';

    /** Pay for days before the joining date (never earned; kept as its own line). */
    public function beforeJoiningAmount(): float
    {
        return (float) optional($this->items->firstWhere('component_name', self::BEFORE_JOINING))->amount;
    }

    public const ATTENDANCE_DEDUCTION = 'Leave/Attendance Deduction';

    /** Paid leave taken in the salary month, by type: ['EL' => 1, 'CL' => 0.5, 'ML' => 0] (a half day is 0.5). */
    public function leaveDaysByType(): array
    {
        $period = optional($this->run)->period;
        $types = app(\App\Repositories\AttendanceRepository::class)->orderedLeaveTypes()->filter(function (LeaveType $type) {
            return $type->is_paid && strtoupper((string) $type->code) !== LeaveType::LOSS_OF_PAY;
        });
        $taken = ! $period ? collect() : AttendanceEntry::where('employee_id', $this->employee_id)
            ->whereBetween('attendance_date', [Carbon::parse($period->start_date)->toDateString(), Carbon::parse($period->end_date)->toDateString()])
            ->where('status', \App\Support\PayrollConstants::ATTENDANCE_LEAVE)
            ->selectRaw("leave_type_id, SUM(CASE WHEN leave_day_part IN ('first_half', 'second_half') THEN 0.5 ELSE 1 END) AS total")
            ->groupBy('leave_type_id')
            ->pluck('total', 'leave_type_id');

        return $types->mapWithKeys(function (LeaveType $type) use ($taken) {
            return [$type->code => (float) ($taken[$type->id] ?? 0)];
        })->all();
    }

    /**
     * Payslip earnings by salary part (Basic, DA, earning heads, Other), each as earned this month:
     * monthly × paid days ÷ month days, plus its share of the leave-day pay. Days before joining and
     * unpaid days are already out of these amounts, so those two lines are not shown separately.
     *
     * @return array lines [[name, amount]], total, folded (ids of items the lines replace)
     */
    public function payslipEarnings(): array
    {
        $formula = function (PayrollItem $item) {
            return (string) ($item->meta['formula'] ?? '');
        };
        $isEarning = function (PayrollItem $item) {
            return ($item->meta['pay_treatment'] ?? ($item->component_type === PayrollConstants::COMPONENT_EARNING ? PayrollConstants::TREATMENT_EARNING : null)) === PayrollConstants::TREATMENT_EARNING;
        };

        // Basic, DA, the earning heads the employee has, and Other with the heads marked "Other".
        $otherHeads = SalaryHead::withTrashed()->where('is_other', true)->where('is_system', false)->get()->map->variable()->all();
        $parts = ['basic' => ['Basic', $this->monthlyRate(SalaryHead::BASIC)], 'da' => ['DA', $this->monthlyRate(SalaryHead::DA)]];
        $otherMonthly = $this->monthlyRate(SalaryHead::OTHER);
        // What makes up Other: its own rate and the heads marked "Other" (for a detailed payslip).
        $otherInside = [SalaryHead::OTHER => $otherMonthly];
        $folded = [];
        $itemsTotal = 0.0;
        $leave = null;
        foreach ($this->items as $item) {
            $key = $formula($item);
            if ($isEarning($item) && preg_match('/^(basic|da|other|head_[a-z0-9_]+)$/', $key)) {
                if (in_array($key, $otherHeads, true)) {
                    $otherMonthly += (float) $item->amount;
                    $otherInside[$key] = ($otherInside[$key] ?? 0) + (float) $item->amount;
                } elseif (strpos($key, SalaryHead::VARIABLE_PREFIX) === 0) {
                    $parts[$key] = [$item->component_name, (float) $item->amount];
                }
                $folded[] = $item->id;
                $itemsTotal += (float) $item->amount;
            } elseif ($isEarning($item) && strpos($key, 'leave_day_basis') !== false) {
                $leave = $item;
                $folded[] = $item->id;
                $itemsTotal += (float) $item->amount;
            } elseif (in_array($item->component_name, [self::BEFORE_JOINING, self::ATTENDANCE_DEDUCTION], true)) {
                $folded[] = $item->id;
                $itemsTotal -= (float) $item->amount;
            }
        }
        $parts['other'] = ['Other', $otherMonthly];

        $monthDays = (float) $this->payable_days + (float) $this->lop_days;
        $ratio = $monthDays > 0 ? min(1, (float) $this->payable_days / $monthDays) : 0.0;
        $earned = [];
        foreach ($parts as $key => [$name, $monthly]) {
            $earned[$key] = $monthly * $ratio;
        }

        // Leave-day pay goes to the parts it was worked on (older salaries: all parts).
        if ($leave) {
            $leaveParts = $leave->meta['leave_parts'] ?? $this->leavePartsFromRule($leave) ?? array_keys($parts);
            if (array_intersect($leaveParts, ['gross', 'ctc'])) {
                $leaveParts = array_keys($parts);
            }
            $weights = array_filter(array_intersect_key(array_map(function ($part) {
                return $part[1];
            }, $parts), array_flip($leaveParts)));
            if (! $weights) {
                $weights = ['basic' => 1];
            }
            foreach ($weights as $key => $weight) {
                $earned[$key] += (float) $leave->amount * $weight / array_sum($weights);
            }
        }

        $earned = array_map(function ($amount) {
            return round($amount, 2);
        }, $earned);
        // Paise left by rounding go to the biggest part, so the total matches the salary lines.
        $total = round($itemsTotal, 2);
        $difference = round($total - array_sum($earned), 2);
        if ($difference != 0 && $earned) {
            $biggest = array_search(max($earned), $earned, true);
            $earned[$biggest] = round($earned[$biggest] + $difference, 2);
        }

        // Payslip lines: only parts paid this month, named and ordered as in the salary head master.
        $heads = SalaryHead::withTrashed()->get()->keyBy(function (SalaryHead $head) {
            return $head->variable();
        });
        $keys = array_keys(array_filter($earned, function ($amount) {
            return abs($amount) >= 0.01;
        }));
        usort($keys, function ($a, $b) use ($heads) {
            return [optional($heads->get($a))->sequence ?? 9999, $a] <=> [optional($heads->get($b))->sequence ?? 9999, $b];
        });
        $lines = [];
        foreach ($keys as $key) {
            $lines[] = [optional($heads->get($key))->name ?: $parts[$key][0], $earned[$key]];
        }

        // Other split back into its heads, in proportion to their monthly amounts (paise to the biggest).
        $otherParts = [];
        $otherMonthlyTotal = array_sum($otherInside);
        if (abs($earned['other'] ?? 0) >= 0.01 && $otherMonthlyTotal > 0) {
            foreach ($otherInside as $key => $monthly) {
                if (abs($monthly) >= 0.01) {
                    $otherParts[$key] = round($earned['other'] * $monthly / $otherMonthlyTotal, 2);
                }
            }
            $rest = round($earned['other'] - array_sum($otherParts), 2);
            if ($rest != 0 && $otherParts) {
                $biggest = array_search(max($otherParts), $otherParts, true);
                $otherParts[$biggest] = round($otherParts[$biggest] + $rest, 2);
            }
            uksort($otherParts, function ($a, $b) use ($heads) {
                return [optional($heads->get($a))->sequence ?? 9999, $a] <=> [optional($heads->get($b))->sequence ?? 9999, $b];
            });
        }
        $otherLines = [];
        foreach ($otherParts as $key => $amount) {
            $otherLines[] = [optional($heads->get($key))->name ?: $key, $amount];
        }

        // earned / monthly by part key (basic, da, other, head_<code>) for sheets that place each part in its own row.
        // other_monthly / other_parts: what Other is made of, by head variable (monthly rate / earned this month).
        return ['lines' => $lines, 'other_lines' => $otherLines, 'other_monthly' => $otherInside, 'other_parts' => $otherParts, 'names' => array_map(function ($part) {
            return $part[0];
        }, $parts), 'total' => $total, 'folded' => $folded, 'earned' => $earned, 'monthly' => array_map(function ($part) {
            return $part[1];
        }, $parts)];
    }

    /** Salaries worked out before the parts were saved on the line: the Leave Pay Rule of that month. */
    private function leavePartsFromRule(PayrollItem $leave): ?array
    {
        $period = optional($this->run)->period;
        if (! $period || strpos((string) ($leave->meta['formula'] ?? ''), 'leave_pay_wage') === false) {
            return null;
        }
        $start = \Carbon\Carbon::parse($period->start_date);
        $rule = LeavePayRule::forMonth($start->copy()->startOfMonth(), $start->copy()->endOfMonth());

        return $rule ? (optional($rule->wageBasis)->parts ?: null) : null;
    }

    /** Salary actually earned in the month: earnings less the days before joining. */
    public function earnedGross(): float
    {
        return round((float) $this->gross_pay - $this->beforeJoiningAmount(), 2);
    }

    /** Gross as on the paysheet: earned salary parts plus other earnings (arrears, corrections). */
    public function paidGross(): float
    {
        $earnings = $this->payslipEarnings();
        $other = $this->items->filter(function (PayrollItem $item) use ($earnings) {
            $treatment = $item->meta['pay_treatment'] ?? ($item->component_type === PayrollConstants::COMPONENT_EARNING ? PayrollConstants::TREATMENT_EARNING : null);

            return $treatment === PayrollConstants::TREATMENT_EARNING && ! in_array($item->id, $earnings['folded'], true);
        })->sum('amount');

        return round($earnings['total'] + (float) $other, 2);
    }

    /** Salary rows of a run in Sr. No. order (employees without one last, by code). */
    public static function ofRunInSerialOrder(int $runId, array $with = ['employee']): \Illuminate\Support\Collection
    {
        return static::with($with)
            ->where('payroll_run_id', $runId)
            ->get()
            ->sortBy(function (self $row) {
                $employee = $row->employee;

                return \App\Models\Employee::serialSortKey($employee);
            })
            ->values();
    }

    /** Deductions without the days before joining (those are not earned, so not "deducted"). */
    public function realDeductions(): float
    {
        return round((float) $this->total_deductions - $this->beforeJoiningAmount(), 2);
    }
}
