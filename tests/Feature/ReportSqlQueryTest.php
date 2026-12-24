<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Support\SqlConsole;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Reports → SQL Query reads data only: writes are refused by the check and by the database itself. */
class ReportSqlQueryTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    public function test_a_select_returns_rows_and_is_logged(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('payroll-reports.sql'))->assertOk()->assertSee('data-sql-query', false)->assertDontSee('data-sql-table="users"', false);
        $this->assertStringContainsString(route('payroll-reports.sql'), $this->get(route('payroll-reports.index'))->getContent(), 'Button on Reports');

        $count = DB::connection(SqlConsole::CONNECTION)->table('employees')->count();
        $this->postJson(route('payroll-reports.sql.run'), ['sql' => "SELECT COUNT(*) AS total, 'Update; it' AS label FROM employees;"])
            ->assertOk()
            ->assertJsonPath('columns', ['total', 'label'])
            ->assertJsonPath('rows.0.0', $count)
            ->assertJsonPath('rows.0.1', 'Update; it');
        $this->assertDatabaseHas('activity_logs', ['module' => 'reports', 'action' => 'sql_query']);

        // A big result comes 1,000 rows at a time until every row is shown; the CSV has every row.
        $big = 'SELECT a.id, b.id AS other FROM permissions a CROSS JOIN permissions b ORDER BY a.id, b.id';
        $total = DB::connection(SqlConsole::CONNECTION)->table('permissions')->count() ** 2;
        $this->assertGreaterThan(SqlConsole::MAX_ROWS, $total);
        $shown = 0;
        do {
            $chunk = $this->postJson(route('payroll-reports.sql.run'), ['sql' => $big, 'skip' => $shown])->assertOk()->json();
            $this->assertSame($shown + 1, $chunk['from']);
            $shown += $chunk['count'];
        } while ($chunk['more']);
        $this->assertSame($total, $shown);

        $csv = $this->post(route('payroll-reports.sql.csv'), ['sql' => $big])->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertSame($total + 1, count($lines), 'Header + every row');
        $this->assertStringContainsString('id,other', $lines[0]);

        // The connection still works after a result left half read.
        $this->postJson(route('payroll-reports.sql.run'), ['sql' => 'SELECT 1 AS one'])->assertOk()->assertJsonPath('rows.0.0', 1);
    }

    public function test_anything_that_writes_or_reads_logins_is_refused(): void
    {
        $this->actingAs($this->admin());
        $refused = [
            'UPDATE employees SET name = name',
            'DELETE FROM employees',
            "INSERT INTO departments (name) VALUES ('x')",
            'DROP TABLE employees',
            'SELECT 1; DELETE FROM employees',
            'SELECT * FROM employees FOR UPDATE',
            'SELECT name INTO @x FROM employees LIMIT 1',
            "SELECT * FROM employees INTO OUTFILE '/tmp/x'",
            'SELECT 1 /* hidden */',
            'SELECT SLEEP(30)',
            'SELECT email, password FROM users',
            'SELECT * FROM `sessions`',
            'SELECT * FROM mysql.user',
            'SET autocommit = 0',
            'WITH x AS (SELECT 1) DELETE FROM employees',
        ];
        foreach ($refused as $sql) {
            $this->postJson(route('payroll-reports.sql.run'), ['sql' => $sql])->assertStatus(422)->assertJsonValidationErrors('sql');
        }
        $this->post(route('payroll-reports.sql.csv'), ['sql' => 'DELETE FROM employees'])->assertSessionHasErrors('sql');
        $this->assertSame(Employee::count(), DB::connection(SqlConsole::CONNECTION)->table('employees')->count());
    }

    public function test_the_connection_itself_is_read_only(): void
    {
        $pdo = DB::connection(SqlConsole::CONNECTION)->getPdo();
        $pdo->exec('SET SESSION TRANSACTION READ ONLY');
        $this->expectException(\PDOException::class);
        // Even past the text check, MySQL refuses the write (no row would change anyway).
        $pdo->exec('UPDATE employees SET updated_at = updated_at WHERE id = 0');
    }

    public function test_only_roles_with_the_permission_can_use_it(): void
    {
        $role = \App\Models\Role::create(['code' => 'reports_only', 'name' => 'Reports only']);
        $role->permissions()->sync(\App\Models\Permission::whereIn('code', ['dashboard.view', 'payroll_reports.view'])->pluck('id'));
        $user = User::create(['name' => 'Report Reader', 'email' => 'report.reader@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->actingAs($user);

        $this->get(route('payroll-reports.sql'))->assertForbidden();
        $this->postJson(route('payroll-reports.sql.run'), ['sql' => 'SELECT 1'])->assertForbidden();
        $this->assertStringNotContainsString(route('payroll-reports.sql'), $this->get(route('payroll-reports.index'))->getContent());
    }
}
