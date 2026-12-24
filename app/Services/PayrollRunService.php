<?php

namespace App\Services;

use App\Models\PayrollEmployee;
use App\Models\PayrollRun;
use App\Repositories\PayrollRunRepository;
use App\Support\PayrollConstants;
use App\Support\PayrollInputs;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PayrollRunService
{
    private PayrollRunRepository $payrollRuns;

    public function __construct(PayrollRunRepository $payrollRuns)
    {
        $this->payrollRuns = $payrollRuns;
    }

    /** Calculate Payroll for a month; the run remembers the inputs it was calculated with. */
    public function calculateDraft(string $periodMonth, bool $onlyExisting = false): PayrollRun
    {
        return Cache::lock('payroll-calculate:' . DB::connection()->getDatabaseName() . ':' . $periodMonth, 600)->block(300, function () use ($periodMonth, $onlyExisting) {
            // Taken before: a change made while it runs is picked up the next time.
            $inputs = PayrollInputs::fingerprint();
            $run = $this->payrollRuns->calculateDraft($periodMonth, true, $onlyExisting);
            // A category user calculated only their category: the month as a whole is not up to date yet.
            if (! \App\Support\CategoryAccess::limited()) {
                PayrollRun::whereKey($run->id)->update(['inputs_fingerprint' => $inputs]);
            }

            return $run;
        });
    }

    /**
     * A run with salaries not yet transferred whose attendance, Salary Master, rules… changed since it was
     * calculated: true (it needs Calculate Payroll again).
     */
    public function isOutdated(?PayrollRun $run): bool
    {
        return $run !== null
            && $run->inputs_fingerprint !== PayrollInputs::fingerprint()
            && PayrollEmployee::where('payroll_run_id', $run->id)->where('status', '!=', PayrollConstants::PAYROLL_PAID)->whereNull('untransferred_at')->exists();
    }

    /**
     * Opening a run: calculated again first when it is outdated (waits for one already running). Every
     * category's salaries, whoever opens it: it only brings saved salaries in line with what changed.
     */
    public function refreshIfOutdated(PayrollRun $run): bool
    {
        return \App\Support\CategoryAccess::unlimited(function () use ($run) {
            return $this->refreshAll($run);
        });
    }

    private function refreshAll(PayrollRun $run): bool
    {
        if (! $this->isOutdated($run)) {
            return false;
        }
        $month = $run->period->period_key;
        $lock = Cache::lock('payroll-calculate:' . DB::connection()->getDatabaseName() . ':' . $month, 600);
        $lock->block(300);
        $lock->release();
        if (! $this->isOutdated($run->fresh())) {
            return false;
        }
        $this->calculateDraft($month, true);

        return true;
    }

    public function releaseAll(string $periodMonth): array
    {
        return $this->payrollRuns->releaseAll($periodMonth);
    }

    public function releaseEmployee(PayrollEmployee $payrollEmployee): PayrollEmployee
    {
        return $this->payrollRuns->releaseEmployee($payrollEmployee);
    }

    public function untransfer(PayrollEmployee $payrollEmployee): PayrollEmployee
    {
        return $this->payrollRuns->untransfer($payrollEmployee);
    }

    public function untransferAll(string $month): array
    {
        return $this->payrollRuns->untransferAll($month);
    }

    public function generateEmployee(\App\Models\Employee $employee, string $periodMonth): PayrollEmployee
    {
        return $this->payrollRuns->generateEmployee($employee, $periodMonth);
    }

    public function recalculateEmployee(PayrollEmployee $payrollEmployee): PayrollEmployee
    {
        return $this->payrollRuns->recalculateEmployee($payrollEmployee, true);
    }

    public function saveAdjustments(PayrollEmployee $payrollEmployee, array $data): PayrollEmployee
    {
        return $this->payrollRuns->saveAdjustments($payrollEmployee, $data);
    }
}
