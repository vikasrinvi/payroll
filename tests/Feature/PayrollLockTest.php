<?php

namespace Tests\Feature;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Salary stays editable (in the same record) until it is transferred; after
 * transfer it is final. "Transfer All" also covers employees who were missed.
 */
class PayrollLockTest extends TestCase
{
    use DatabaseTransactions;

    private const MONTH = '2025-07';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 8, 5, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(string $code): Employee
    {
        $employee = Employee::create([
            'company_id' => optional(Employee::first())->company_id,
            'employee_code' => $code,
            'name' => 'Lock ' . $code,
            'joining_date' => '2025-01-01',
            'status' => PayrollConstants::EMPLOYEE_ACTIVE,
        ]);
        $this->addSalary([
            'employee_id' => $employee->id,
            'effective_from' => '2025-01-01',
            'gross_monthly' => 27000,
            'basic_monthly' => 13500,
            'other_monthly' => 13500,
            'pf_applicable' => false,
            'esic_applicable' => false,
            'income_tax_applicable' => false,
            'status' => PayrollConstants::STATUS_ACTIVE,
        ]);

        return $employee;
    }

    private function row(Employee $employee): PayrollEmployee
    {
        return PayrollEmployee::with('items')->where('employee_id', $employee->id)
            ->whereHas('run.period', function ($query) {
                $query->where('period_key', self::MONTH);
            })->firstOrFail();
    }

    private function generate(): void
    {
        $this->markAttendance(self::MONTH);
        $this->post(route('payroll.calculate'), ['period_month' => self::MONTH])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_draft_salary_is_updated_in_the_same_record_and_keeps_manual_changes(): void
    {
        $employee = $this->employee('LOCK01');
        $this->generate();
        $first = $this->row($employee);
        $netBefore = (float) $first->net_pay;

        // Manual change before transfer.
        $this->put(route('payroll.employees.adjust', $first), [
            'extra_earning' => 1000, 'extra_earning_note' => 'Arrears',
            'extra_deduction' => 400, 'extra_deduction_note' => 'Advance',
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($netBefore + 600, (float) $this->row($employee)->net_pay, 0.01);

        // Attendance changes, then regenerate: same record, new numbers, manual lines kept.
        AttendanceEntry::updateOrCreate(
            ['employee_id' => $employee->id, 'attendance_date' => '2025-07-01'],
            ['status' => PayrollConstants::ATTENDANCE_ABSENT]
        );
        $this->generate();
        $second = $this->row($employee);

        $this->assertSame($first->id, $second->id, 'Recalculation must update the same salary record');
        $this->assertTrue((float) $second->net_pay < $netBefore + 600, 'Absent day must reduce pay');
        $this->assertSame(2, $second->items->filter(function ($item) {
            return ! empty($item->meta['manual']);
        })->count());
        $this->assertSame(1, PayrollEmployee::where('employee_id', $employee->id)->count());

        // Single-employee recalculation also stays in place.
        $this->put(route('payroll.employees.recalculate', $second))->assertSessionHasNoErrors();
        $this->assertSame($first->id, $this->row($employee)->id);

        // Removing the manual changes brings the net back to the calculated amount.
        $this->put(route('payroll.employees.adjust', $second), ['extra_earning' => 0, 'extra_deduction' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->row($employee)->items->filter(function ($item) {
            return ! empty($item->meta['manual']);
        })->count());
    }

    public function test_transferred_salary_is_locked(): void
    {
        $employee = $this->employee('LOCK02');
        $this->generate();
        $row = $this->row($employee);

        $this->put(route('payroll.employees.settle', $row))->assertSessionHasNoErrors();
        $locked = $this->row($employee);
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $locked->status);
        $snapshot = [$locked->net_pay, $locked->updated_at->toDateTimeString(), $locked->items->count()];

        $this->put(route('payroll.employees.adjust', $locked), ['extra_earning' => 5000])->assertSessionHasErrors('salary');
        $this->put(route('payroll.employees.recalculate', $locked))->assertSessionHasErrors('salary');
        $this->put(route('payroll.employees.settle', $locked))->assertSessionHasErrors('salary');

        // With the attendance lock turned on, attendance of a transferred month is final too.
        config(['payroll.payroll_rules.lock_attendance_after_transfer' => true]);
        try {
            AttendanceEntry::create([
                'employee_id' => $employee->id,
                'attendance_date' => '2025-07-02',
                'status' => PayrollConstants::ATTENDANCE_ABSENT,
            ]);
            $this->fail('Attendance of a transferred month must not change');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('attendance_date', $e->errors());
        }
        $this->generate();

        $after = $this->row($employee);
        $this->assertSame($snapshot, [$after->net_pay, $after->updated_at->toDateTimeString(), $after->items->count()]);
    }

    public function test_transfer_all_generates_missed_employees_and_skips_transferred_ones(): void
    {
        $done = $this->employee('LOCK03');
        $this->generate();
        $this->put(route('payroll.employees.settle', $this->row($done)))->assertSessionHasNoErrors();
        $doneSettledAt = $this->row($done)->settled_at->toDateTimeString();

        $draft = $this->employee('LOCK04');
        $this->generate();
        $draftId = $this->row($draft)->id;

        // Forgotten: salary master added after the last "Generate".
        $missed = $this->employee('LOCK05');
        $this->markAttendance(self::MONTH, $missed);

        Carbon::setTestNow(Carbon::create(2025, 8, 6, 12));
        $this->put(route('payroll.release-all'), ['period_month' => self::MONTH])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', function ($message) {
                return strpos($message, 'including 1 whose salary had not been generated yet') !== false;
            });

        $this->assertSame($doneSettledAt, $this->row($done)->settled_at->toDateTimeString(), 'Already transferred salary must not change');
        $this->assertSame($draftId, $this->row($draft)->id);
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $this->row($draft)->status);
        $this->assertSame(PayrollConstants::PAYROLL_PAID, $this->row($missed)->status, 'Missed employee must be generated and transferred');
    }
}
