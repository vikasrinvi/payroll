<?php

namespace App\Support;

use App\Models\PayrollEmployee;
use App\Models\PayrollRun;
use Carbon\Carbon;

/**
 * Salary transfer file of a run for the bank's bulk NEFT upload (generic CSV):
 * one row per employee paid by bank transfer with a net pay above zero.
 * Employees paid by bank without an account number or IFSC are left out and listed.
 */
class BankTransferFile
{
    public const HEADINGS = ['Sr. No.', 'Employee Code', 'Beneficiary Name', 'Bank Name', 'Account Number', 'IFSC', 'Amount', 'Narration'];

    /**
     * @return array{rows: array, skipped: array, drafts: int, total: float}
     */
    public static function build(PayrollRun $run): array
    {
        $run->loadMissing('period');
        $narration = 'Salary ' . Carbon::createFromFormat('Y-m', $run->period->period_key)->format('M Y');
        $rows = [];
        $skipped = [];
        $drafts = 0;
        $total = 0.0;

        foreach (PayrollEmployee::ofRunInSerialOrder($run->id) as $row) {
            $employee = $row->employee;
            $net = round((float) $row->net_pay, 2);
            if (! $employee || $net <= 0 || ! self::paidByBank($employee->payment_mode)) {
                continue;
            }
            if (! $employee->bank_account_number || ! $employee->bank_ifsc) {
                $skipped[] = $employee->employee_code . ' - ' . $employee->name;
                continue;
            }
            if ((int) $row->status !== PayrollConstants::PAYROLL_PAID) {
                $drafts++;
            }
            $rows[] = [
                (int) (count($rows) + 1),
                $employee->employee_code,
                $employee->name,
                (string) $employee->bank_name,
                $employee->bank_account_number,
                strtoupper($employee->bank_ifsc),
                $net,
                $narration,
            ];
            $total += $net;
        }

        return ['rows' => $rows, 'skipped' => $skipped, 'drafts' => $drafts, 'total' => round($total, 2)];
    }

    /** Bank transfer is the default way of paying salary (no mode chosen = bank). */
    private static function paidByBank($mode): bool
    {
        return $mode === null || (int) $mode === PayrollConstants::PAYMENT_BANK;
    }
}
