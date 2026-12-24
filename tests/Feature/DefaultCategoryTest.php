<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Lists open on the default Employee Category (Office Staff) and can be cleared to everyone;
 * Sr. No. counts 1, 2, 3… in the sequence order, whatever numbers are stored (1…10, 50 → 11).
 */
class DefaultCategoryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_settings_decide_the_default_category_everywhere(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $office = EmployeeCategory::firstOrCreate(['name' => 'Office Staff'], ['status' => PayrollConstants::STATUS_ACTIVE]);
        $field = EmployeeCategory::firstOrCreate(['name' => 'Field Staff'], ['status' => PayrollConstants::STATUS_ACTIVE]);
        config(['payroll.defaults.employee_category' => 'Office Staff']);
        app(\App\Repositories\SettingRepository::class)->forget();
        $key = \App\Support\CategoryFilter::SETTING;
        $save = function (string $value) use ($key) {
            return $this->put(route('settings.update'), ['app_name' => 'Baidyanath Payroll', $key => $value]);
        };

        // Nothing saved: the setup value.
        $this->assertSame((string) $office->id, \App\Support\CategoryFilter::defaultKey());

        $save((string) $field->id)->assertSessionHasNoErrors();
        $this->assertSame((string) $field->id, \App\Support\CategoryFilter::defaultKey());
        foreach (['settings.edit', 'employees.quick', 'salary-master.index', 'attendance.index', 'employees.index', 'payroll-reports.index'] as $page) {
            $this->assertMatchesRegularExpression('/value="' . $field->id . '"\s+selected/', $this->get(route($page))->assertOk()->getContent(), $page);
        }
        $this->assertSame((string) $field->id, (string) app(\App\Services\QuickEmployeeSaver::class)->newRecord()['employee_category_id']);

        // All categories: lists open on everyone.
        $save(\App\Support\CategoryFilter::ALL)->assertSessionHasNoErrors();
        $this->assertSame([], \App\Support\CategoryFilter::defaultKeys());

        // Not a live category: refused. An inactive saved one falls back to the setup value.
        $save('999999')->assertSessionHasErrors($key);
        $save((string) $field->id);
        $field->update(['status' => PayrollConstants::STATUS_INACTIVE]);
        $this->assertSame((string) $office->id, \App\Support\CategoryFilter::defaultKey());
        $this->get(route('settings.edit'))->assertOk()->assertDontSee('value="' . $field->id . '"', false);

        // Reset: the setup value again.
        $this->delete(route('settings.reset'))->assertSessionHasNoErrors();
        $this->assertSame((string) $office->id, \App\Support\CategoryFilter::defaultKey());
    }

    public function test_no_modal_closes_on_an_outside_click_or_escape(): void
    {
        $views = (new \Symfony\Component\Finder\Finder())->files()->in(resource_path('views'))->name('*.blade.php');
        $found = 0;
        foreach ($views as $view) {
            preg_match_all('/<div class="modal fade[^>]*>/', $view->getContents(), $modals);
            foreach ($modals[0] as $modal) {
                $found++;
                $this->assertStringContainsString('data-bs-backdrop="static"', $modal, $view->getRelativePathname());
                $this->assertStringContainsString('data-bs-keyboard="false"', $modal, $view->getRelativePathname());
            }
        }
        $this->assertGreaterThan(0, $found);
    }

    public function test_lists_open_on_the_default_category_and_count_serials_in_order(): void
    {
        $this->actingAs(User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail());
        $office = EmployeeCategory::firstOrCreate(['name' => 'Office Staff'], ['status' => PayrollConstants::STATUS_ACTIVE]);
        $field = EmployeeCategory::firstOrCreate(['name' => 'Field Staff'], ['status' => PayrollConstants::STATUS_ACTIVE]);
        config(['payroll.defaults.employee_category' => 'Office Staff']);

        Employee::query()->update(['serial_no' => null]);
        $company = optional(Employee::first())->company_id;
        $make = function (string $code, ?int $serial, int $category) use ($company) {
            return Employee::create(['company_id' => $company, 'employee_code' => $code, 'name' => 'Cat ' . $code, 'serial_no' => $serial,
                'employee_category_id' => $category, 'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE]);
        };
        $make('DC03', 50, $office->id);
        $make('DC01', 7, $office->id);
        $make('DC02', 8, $field->id);

        $this->assertSame([(string) $office->id], \App\Support\CategoryFilter::defaultKeys());

        // Not sent: Office Staff only, numbered 1, 2 (stored 7 and 50).
        $html = $this->getJson(route('tables.rows', ['table' => 'employees', 'search' => 'Cat DC']))->assertOk()->json('html');
        $this->assertStringContainsString('Cat DC01', $html);
        $this->assertStringContainsString('Cat DC03', $html);
        $this->assertStringNotContainsString('Cat DC02', $html);
        $this->assertLessThan(strpos($html, 'Cat DC03'), strpos($html, 'Cat DC01'));
        $this->assertStringNotContainsString('>50<', $html);
        $this->assertMatchesRegularExpression('/<td class="fw-medium">2<\/td>/', $html);

        // Sent empty (Clear): everyone.
        $html = $this->getJson(route('tables.rows', ['table' => 'employees', 'search' => 'Cat DC', 'f_category' => ['']]))->assertOk()->json('html');
        $this->assertStringContainsString('Cat DC02', $html);

        // Quick sheets: the default picked in the filter; Salary Master the same way.
        $this->get(route('employees.quick'))->assertOk()->assertSee('value="' . $office->id . '" selected', false);
        $this->get(route('salary-master.index'))->assertOk()->assertSee('value="' . $office->id . '" selected', false);
    }
}
