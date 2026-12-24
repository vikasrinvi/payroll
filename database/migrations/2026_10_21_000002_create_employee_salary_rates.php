<?php

use App\Support\FastSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salary Master becomes a rate master: one row per employee, salary head and period
 * (employee_salary_rates), each head with its own From / To history. Basic, DA, Other,
 * Loan Amount, Other Expense and Fixed TDS become salary heads too (system heads).
 * Gross is never stored: it is the total of the Add heads.
 *
 * Replaces employee_salary_histories (+ employee_salary_head_amounts), the unused salary
 * columns on employees and the per-part salary snapshot columns on payroll_employees.
 * One way: the old tables are gone afterwards.
 */
class CreateEmployeeSalaryRates extends Migration
{
    /** code => [name, add (1) / deduct (2), sequence, shown under Other] */
    private const SYSTEM_HEADS = [
        'basic' => ['Basic', 1, 10, false],
        'da' => ['DA', 1, 20, false],
        'other' => ['Other', 1, 90, true],
        'loan_amount' => ['Loan Amount', 2, 130, false],
        'other_expense' => ['Other Expense', 2, 135, false],
        'tds' => ['Fixed TDS', 2, 140, false],
    ];

    /** Existing heads the paysheet already showed inside "Other". */
    private const OTHER_HEADS = ['cca'];

    public function up()
    {
        // A new database already has the final tables (create migrations): only the rate table and the built-in heads.
        if (! Schema::hasTable('employee_salary_histories')) {
            $this->addSystemHeads();
            $this->createRateTable();

            return;
        }

        Schema::table('salary_heads', function (Blueprint $table) {
            $table->unsignedTinyInteger('add_deduct')->default(1)->after('name')->comment('1 = Add, 2 = Deduct');
            $table->boolean('is_other')->default(false)->after('add_deduct')->comment('Shown inside Other in reports, paysheet and payslip');
            $table->boolean('is_system')->default(false)->after('is_other')->comment('Basic, DA… : cannot be deleted');
        });
        DB::table('salary_heads')->where('head_type', 'deduction')->update(['add_deduct' => 2]);
        DB::table('salary_heads')->whereIn('code', self::OTHER_HEADS)->update(['is_other' => true]);
        Schema::table('salary_heads', function (Blueprint $table) {
            $table->dropColumn('head_type');
        });

        $this->addSystemHeads();
        $this->createRateTable();
        $this->moveSalaryHistories();
        $this->moveSnapshots();

        Schema::drop('employee_salary_head_amounts');
        Schema::drop('employee_salary_histories');
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['gross_monthly', 'basic_monthly', 'hra_monthly', 'allowance_monthly', 'fixed_deduction_monthly']);
        });
    }

    private function addSystemHeads(): void
    {
        $now = now();
        foreach (self::SYSTEM_HEADS as $code => [$name, $addDeduct, $sequence, $isOther]) {
            DB::table('salary_heads')->insert([
                'code' => $code, 'name' => $name, 'add_deduct' => $addDeduct, 'is_other' => $isOther, 'is_system' => true,
                'sequence' => $sequence, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    private function createRateTable(): void
    {
        FastSchema::create('employee_salary_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('salary_head_id')->constrained('salary_heads');
            $table->decimal('amount', 12, 2)->nullable()->comment('Fixed monthly amount');
            $table->decimal('rate', 6, 3)->nullable()->comment('Or % of Basic');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->index(['employee_id', 'effective_from'], 'salary_rates_employee_from_index');
        });
    }

    /** Every salary entry becomes one rate row per head; the same amount carried on is one row. */
    private function moveSalaryHistories(): void
    {
        $heads = DB::table('salary_heads')->pluck('id', 'code');
        $columns = ['basic' => 'basic_monthly', 'da' => 'da_monthly', 'other' => 'other_monthly',
            'loan_amount' => 'loan_amount_monthly', 'other_expense' => 'other_expense_monthly', 'tds' => 'tds_monthly'];
        $headAmounts = DB::table('employee_salary_head_amounts')->get()->groupBy('employee_salary_history_id');
        $histories = DB::table('employee_salary_histories')->whereNull('deleted_at')->where('status', 1)
            ->orderBy('employee_id')->orderBy('effective_from')->get();

        $rows = [];
        $open = []; // employee|head => index in $rows of the last row
        foreach ($histories as $history) {
            $amounts = [];
            foreach ($columns as $code => $column) {
                $amounts[$heads[$code]] = (float) $history->$column;
            }
            foreach ($headAmounts->get($history->id, []) as $head) {
                $amounts[$head->salary_head_id] = (float) $head->amount;
            }
            foreach ($amounts as $headId => $amount) {
                if ($amount <= 0 && $headId !== $heads['basic']) {
                    continue;
                }
                $key = $history->employee_id . '|' . $headId;
                $last = isset($open[$key]) ? $rows[$open[$key]] : null;
                $continues = $last && (float) $last['amount'] === $amount && $last['effective_to'] !== null
                    && date('Y-m-d', strtotime($last['effective_to'] . ' +1 day')) === $history->effective_from;
                if ($continues) {
                    $rows[$open[$key]]['effective_to'] = $history->effective_to;
                    continue;
                }
                $open[$key] = count($rows);
                $rows[] = [
                    'employee_id' => $history->employee_id, 'salary_head_id' => $headId, 'amount' => $amount,
                    'effective_from' => $history->effective_from, 'effective_to' => $history->effective_to,
                    'created_at' => $history->created_at, 'updated_at' => $history->updated_at,
                    'created_by' => $history->created_by, 'updated_by' => $history->updated_by,
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('employee_salary_rates')->insert($chunk);
        }

        // Slab TDS was chosen per salary; it is the employee's choice now (latest salary wins).
        $latest = $histories->groupBy('employee_id')->map->last();
        foreach ($latest->groupBy('income_tax_applicable') as $applicable => $entries) {
            DB::table('employees')->whereIn('id', $entries->pluck('employee_id'))->update(['income_tax_applicable' => (bool) $applicable]);
        }
    }

    /** The month's salary rates kept with each payroll row, as head code => monthly amount. */
    private function moveSnapshots(): void
    {
        Schema::table('payroll_employees', function (Blueprint $table) {
            $table->json('rates_snapshot')->nullable()->after('employee_id')->comment('Monthly rates of the month: head code => amount');
        });

        // Heads (HRA, Special Allowance…) were not snapshotted: take them from the salary entry of that month.
        $headCodes = DB::table('salary_heads')->pluck('code', 'id');
        $headAmounts = DB::table('employee_salary_head_amounts')->get()->groupBy('employee_salary_history_id');
        $histories = DB::table('employee_salary_histories')->whereNull('deleted_at')->where('status', 1)
            ->orderBy('effective_from')->get()->groupBy('employee_id');
        $rows = DB::table('payroll_employees as pe')
            ->join('payroll_runs as r', 'r.id', '=', 'pe.payroll_run_id')
            ->join('payroll_periods as p', 'p.id', '=', 'r.payroll_period_id')
            ->get(['pe.*', 'p.start_date', 'p.end_date']);
        foreach ($rows as $row) {
            $rates = [
                'basic' => (float) $row->basic_monthly_snapshot, 'da' => (float) $row->da_monthly_snapshot,
                'other' => (float) $row->other_monthly_snapshot, 'loan_amount' => (float) $row->loan_amount_monthly_snapshot,
                'other_expense' => (float) $row->other_expense_monthly_snapshot,
            ];
            $history = collect($histories->get($row->employee_id, []))->filter(function ($history) use ($row) {
                return $history->effective_from <= $row->end_date && ($history->effective_to === null || $history->effective_to >= $row->start_date);
            })->last();
            if ($history) {
                foreach ($headAmounts->get($history->id, []) as $head) {
                    $rates[$headCodes[$head->salary_head_id]] = (float) $head->amount;
                }
                $rates['tds'] = (float) $history->tds_monthly;
            }
            DB::table('payroll_employees')->where('id', $row->id)->update(['rates_snapshot' => json_encode(array_filter($rates, function ($amount, $code) {
                return $amount != 0 || $code === 'basic';
            }, ARRAY_FILTER_USE_BOTH))]);
        }

        Schema::table('payroll_employees', function (Blueprint $table) {
            $table->dropColumn(['gross_monthly_snapshot', 'basic_monthly_snapshot', 'da_monthly_snapshot', 'other_monthly_snapshot',
                'loan_amount_monthly_snapshot', 'other_expense_monthly_snapshot', 'hra_monthly_snapshot', 'allowance_monthly_snapshot',
                'fixed_deduction_monthly_snapshot']);
        });
    }

    public function down()
    {
        throw new RuntimeException('The salary rate master cannot be rolled back: restore a backup taken before this migration.');
    }
}
