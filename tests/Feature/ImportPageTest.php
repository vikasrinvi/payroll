<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Admin → Import Old Data: upload, trial, then import. */
class ImportPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 12, 10));
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function upload(string $name): UploadedFile
    {
        $copy = tempnam(sys_get_temp_dir(), 'imp');
        copy(base_path('tests/Fixtures/legacy/' . $name), $copy);

        return new UploadedFile($copy, $name, 'text/csv', null, true);
    }

    private function files(): array
    {
        return [
            'emp_mast' => $this->upload('EMP_MAST.csv'),
            'designation' => $this->upload('DESIGNATION.csv'),
            'emprate_mast' => $this->upload('EMPRATE_MAST.csv'),
        ];
    }

    public function test_page_opens(): void
    {
        $this->get(route('imports.index'))->assertOk()->assertSee('Import Old Data');
    }

    public function test_check_saves_nothing_and_import_saves(): void
    {
        $this->post(route('imports.preview'), $this->files())
            ->assertOk()
            ->assertSee('Trial')
            ->assertSee('Import now');
        $this->assertNull(Employee::where('employee_code', 'T9001')->first());

        $token = session('legacy_import_token');
        $this->assertNotEmpty($token);

        $this->post(route('imports.commit'), ['token' => $token])->assertOk()->assertSee('Imported');
        $this->assertNotNull(Employee::where('employee_code', 'T9001')->first());
        $this->assertNull(session('legacy_import_token'), 'Uploads are used once');
    }

    public function test_import_needs_the_checked_files(): void
    {
        $this->postJson(route('imports.commit'), ['token' => 'not-mine'], ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422);
        $this->postJson(route('imports.preview'), [], ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422)->assertJsonValidationErrors(['emp_mast', 'designation', 'emprate_mast']);
    }

    public function test_salary_file_alone_goes_to_employees_already_in_the_app(): void
    {
        $this->post(route('imports.preview'), ['emp_mast' => $this->upload('EMP_MAST.csv'), 'designation' => $this->upload('DESIGNATION.csv')])->assertOk();
        $this->post(route('imports.commit'), ['token' => session('legacy_import_token')])->assertOk()->assertSee('Imported');
        $employee = Employee::where('employee_code', 'T9001')->firstOrFail();
        $this->assertSame(0, \App\Models\EmployeeSalaryRate::where('employee_id', $employee->id)->count());

        $this->post(route('imports.preview'), ['emprate_mast' => $this->upload('EMPRATE_MAST.csv')])->assertOk()->assertSee('Trial');
        $this->assertSame(0, \App\Models\EmployeeSalaryRate::where('employee_id', $employee->id)->count(), 'Trial saves nothing');

        $this->post(route('imports.commit'), ['token' => session('legacy_import_token')])->assertOk()->assertSee('Imported');
        $this->assertGreaterThan(0, \App\Models\EmployeeSalaryRate::where('employee_id', $employee->id)->count());
        $this->assertSame(1, Employee::where('employee_code', 'T9001')->count(), 'Employees are not touched');
    }

    public function test_report_only_serves_import_files(): void
    {
        $this->get(route('imports.report', '..%2F..%2F.env'))->assertNotFound();
        $this->get(route('imports.report', 'legacy-import-20000101-000000.csv'))->assertNotFound();
    }
}
