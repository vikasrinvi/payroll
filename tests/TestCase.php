<?php

namespace Tests;

use App\Models\Employee;
use App\Models\Holiday;
use App\Support\PayrollConstants;
use App\Support\WeeklyOff;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // A cached config (php artisan config:cache / optimize) ignores phpunit.xml, so tests would
        // run on the real database. Stop before touching anything.
        $database = config('database.connections.' . config('database.default') . '.database');
        if (! app()->environment('testing') || $database !== 'payroll_system_test') {
            $this->fail("Tests must run on payroll_system_test in the testing environment (now: {$database}, " . app()->environment() . '). Run: php artisan config:clear');
        }
        $this->filesBefore = $this->generatedFiles();
        // Lists open on the default Employee Category (Office Staff); tests see everyone unless they set it
        // (DefaultCategoryTest checks the default itself).
        config(['payroll.defaults.employee_category' => '']);
    }

    /** Generated files (PDFs, exports) there before the test: anything the test made is deleted after it. */
    private array $filesBefore = [];

    private function generatedFiles(): array
    {
        $files = [];
        foreach (\App\Support\GeneratedFiles::FOLDERS as $folder) {
            foreach (glob(storage_path('app/' . $folder . '/*')) ?: [] as $file) {
                $files[$file] = true;
            }
        }

        return $files;
    }

    protected function tearDown(): void
    {
        foreach (array_diff_key($this->generatedFiles(), $this->filesBefore) as $file => $made) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        parent::tearDown();
    }

    /** An Employee Category for employee forms (the field is required): the first one, or a test one. */
    protected function defaultCategoryId(): int
    {
        return (int) (\App\Models\EmployeeCategory::value('id')
            ?: \App\Models\EmployeeCategory::create(['code' => 'TST', 'name' => 'Test Category', 'status' => PayrollConstants::STATUS_ACTIVE])->id);
    }

    /**
     * The content of a download, whether streamed or a finished file (exports are made as files by
     * background jobs; with the "sync" queue in tests the file is sent back at once).
     */
    protected function downloaded(\Illuminate\Testing\TestResponse $response): string
    {
        $base = $response->baseResponse;
        if ($base instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            return (string) file_get_contents($base->getFile()->getPathname());
        }

        return (string) $response->streamedContent();
    }

    /**
     * Add Salary form data: $amounts head code => amount, or [value, 'percent'] for a % of Basic.
     * Heads not given are sent empty (= not used from that date).
     */
    protected function salaryForm(Employee $employee, string $from, array $amounts, array $extra = []): array
    {
        $rates = [];
        foreach (\App\Models\SalaryHead::where('is_active', true)->get() as $head) {
            $value = $amounts[$head->code] ?? '';
            $rates[$head->id] = is_array($value) ? ['value' => $value[0], 'type' => $value[1]] : ['value' => $value, 'type' => 'amount'];
        }

        return array_merge(['employee_id' => $employee->id, 'effective_from' => $from, 'income_tax_applicable' => 0, 'rates' => $rates], $extra);
    }

    /**
     * A test salary written the short way (one entry): basic_monthly, da_monthly, other_monthly,
     * loan_amount_monthly, other_expense_monthly, tds_monthly and heads[head id => amount] become one
     * rate row per head from effective_from; PF / ESIC / TDS choices go on the employee.
     * gross_monthly is ignored: gross is always the total of the Add heads.
     */
    protected function addSalary(array $data): \Illuminate\Support\Collection
    {
        $employee = Employee::findOrFail($data['employee_id']);
        if (isset($data['status']) && (int) $data['status'] !== PayrollConstants::STATUS_ACTIVE) {
            return collect();
        }
        $heads = \App\Models\SalaryHead::pluck('id', 'code');
        $columns = ['basic_monthly' => 'basic', 'da_monthly' => 'da', 'other_monthly' => 'other', 'loan_amount_monthly' => 'loan_amount',
            'other_expense_monthly' => 'other_expense', 'tds_monthly' => 'tds'];
        $amounts = [];
        foreach ($columns as $field => $code) {
            if (isset($data[$field])) {
                $amounts[$heads[$code]] = (float) $data[$field];
            }
        }
        foreach ($data['heads'] ?? [] as $headId => $amount) {
            $amounts[(int) $headId] = (float) $amount;
        }

        $rows = collect();
        foreach ($amounts as $headId => $amount) {
            if ($amount > 0 || $headId === $heads['basic']) {
                $rows->push(\App\Models\EmployeeSalaryRate::create([
                    'employee_id' => $employee->id, 'salary_head_id' => $headId, 'amount' => $amount,
                    'effective_from' => $data['effective_from'], 'effective_to' => $data['effective_to'] ?? null,
                ]));
            }
        }

        $flags = array_intersect_key($data, array_flip(['pf_applicable', 'pf_rule_id', 'esic_applicable', 'income_tax_applicable']));
        if (array_key_exists('pf_applicable', $flags) && ! $flags['pf_applicable']) {
            $flags['pf_rule_id'] = null;
        }
        if ($flags) {
            $employee->forceFill($flags)->save();
        }

        return $rows;
    }

    /**
     * Salary is generated only for a fully marked month: every working day (Y-m) that has no
     * attendance yet becomes Present. Days already marked (absent, leave…) are left as they are.
     * Same days as PayrollRunRepository::unmarkedDays(); saved without events, so no salary is touched.
     */
    protected function markAttendance(string $month, ?Employee $only = null): void
    {
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth()->startOfDay();
        $last = $start->copy()->endOfMonth()->startOfDay()->min(Carbon::today()->subDay());
        if ($last->lt($start)) {
            return;
        }

        $holidays = Holiday::where('status', PayrollConstants::STATUS_ACTIVE)->where('type', '!=', 'weekly_off')
            ->whereBetween('holiday_date', [$start->toDateString(), $last->toDateString()])
            ->get()->map(function (Holiday $holiday) {
                return Carbon::parse($holiday->holiday_date)->toDateString();
            })->all();
        $employees = $only ? collect([$only->fresh()]) : Employee::all();
        $marked = DB::table('attendance_entries')->whereNull('deleted_at')->whereIn('employee_id', $employees->pluck('id'))
            ->whereBetween('attendance_date', [$start->toDateString(), $last->toDateString()])
            ->get(['employee_id', 'attendance_date'])
            ->map(function ($entry) {
                return $entry->employee_id . '|' . Carbon::parse($entry->attendance_date)->toDateString();
            })->flip();

        $now = now();
        $rows = [];
        foreach ($employees as $employee) {
            $from = $employee->joining_date && $employee->joining_date->gt($start) ? $employee->joining_date->copy()->startOfDay() : $start->copy();
            $to = $last->copy();
            if ($employee->status === PayrollConstants::EMPLOYEE_SEPARATED && $employee->separation_date && $employee->separation_date->lt($to)) {
                $to = $employee->separation_date->copy()->startOfDay();
            }
            $offDays = WeeklyOff::daysFor($employee);
            for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
                $key = $date->toDateString();
                if (in_array((int) $date->dayOfWeek, $offDays, true) || in_array($key, $holidays, true) || $marked->has($employee->id . '|' . $key)) {
                    continue;
                }
                $rows[] = ['employee_id' => $employee->id, 'attendance_date' => $key, 'status' => PayrollConstants::ATTENDANCE_PRESENT, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('attendance_entries')->insert($chunk);
        }
    }
}
