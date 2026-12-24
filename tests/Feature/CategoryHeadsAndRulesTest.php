<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeCategory;
use App\Models\PayrollComponent;
use App\Models\PayrollEmployee;
use App\Models\PayrollItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalaryHead;
use App\Models\User;
use App\Support\PayrollConstants;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Salary heads and formula rules by Employee Category: one can be for every category (as before), one or
 * several. Salary pays / cuts it only for the employees of those categories; a category user manages only
 * their own category's.
 */
class CategoryHeadsAndRulesTest extends TestCase
{
    use DatabaseTransactions;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private EmployeeCategory $field;
    private EmployeeCategory $hq;
    private Employee $fieldEmployee;
    private Employee $hqEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2025, 9, 5, 10));
        $this->actingAs($this->admin());
        $this->field = EmployeeCategory::firstOrCreate(['name' => 'Field Staff'], ['code' => 'FS', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->hq = EmployeeCategory::firstOrCreate(['name' => 'HQ Staff'], ['code' => 'HQ', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $this->fieldEmployee = $this->employee('97401', 'Field Headman', $this->field);
        $this->hqEmployee = $this->employee('97402', 'HQ Headman', $this->hq);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::where('email', config('payroll_permissions.admin_user.email'))->firstOrFail();
    }

    private function employee(string $code, string $name, EmployeeCategory $category): Employee
    {
        $employee = Employee::create(['company_id' => optional(Employee::first())->company_id, 'employee_code' => $code, 'name' => $name,
            'joining_date' => '2025-01-01', 'status' => PayrollConstants::EMPLOYEE_ACTIVE, 'employee_category_id' => $category->id]);
        $this->addSalary(['employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'basic_monthly' => 20000,
            'pf_applicable' => false, 'esic_applicable' => false, 'income_tax_applicable' => false]);
        $this->markAttendance('2025-07', $employee);

        return $employee;
    }

    private function categoryUser(EmployeeCategory $category, array $codes): User
    {
        $this->actingAs($this->admin());
        $this->post(route('rbac.roles.store'), [
            'code' => 'admin', 'name' => 'Admin', 'status' => 1, 'group' => (string) $category->id,
            'permissions' => Permission::whereIn('code', $codes)->pluck('id')->all(),
        ])->assertSessionHasNoErrors();
        $role = Role::where('employee_category_id', $category->id)->where('name', 'Admin')->firstOrFail();
        $user = User::create(['name' => $category->name . ' Payroll', 'email' => strtolower($category->code) . '.heads@payroll.local', 'password' => bcrypt('secret-pass')]);
        $user->roles()->sync([$role->id]);
        $this->actingAs($user);

        return $user;
    }

    private function generate(Employee $employee): PayrollEmployee
    {
        $this->postJson(route('payroll.employees.generate', $employee), ['period_month' => '2025-07'], self::AJAX)->assertOk();

        return PayrollEmployee::where('employee_id', $employee->id)->latest('id')->firstOrFail();
    }

    private function lines(PayrollEmployee $row): array
    {
        return PayrollItem::where('payroll_employee_id', $row->id)->pluck('amount', 'component_name')->map(function ($amount) {
            return (float) $amount;
        })->all();
    }

    public function test_existing_heads_and_rules_stay_for_every_category(): void
    {
        foreach (SalaryHead::all() as $head) {
            $this->assertSame([], $head->categoryIds(), $head->name);
        }
        $this->assertTrue(SalaryHead::where('code', SalaryHead::BASIC)->firstOrFail()->appliesToCategory($this->field->id));
    }

    public function test_a_head_for_one_category_is_paid_only_to_its_employees(): void
    {
        $this->post(route('salary-master.heads.store'), ['name' => 'Field Kit Allowance', 'sequence' => 150, 'add_deduct' => SalaryHead::ADD,
            'is_active' => 1, 'categories' => [$this->field->id]], self::AJAX)->assertOk();
        $head = SalaryHead::where('name', 'Field Kit Allowance')->firstOrFail();
        $this->assertSame([$this->field->id], $head->categoryIds());
        $rule = PayrollComponent::where('formula', $head->variable())->firstOrFail();
        $this->assertSame([$this->field->id], $rule->categoryIds(), 'Its payroll rule follows the head');

        // Field: given and paid. HQ: refused.
        $basicId = SalaryHead::where('code', SalaryHead::BASIC)->value('id');
        $this->post(route('salary-master.store'), ['employee_id' => $this->fieldEmployee->id, 'effective_from' => '2025-07-01',
            'rates' => [$basicId => ['value' => 20000, 'type' => 'amount'], $head->id => ['value' => 1500, 'type' => 'amount']]], self::AJAX)->assertOk();
        $this->postJson(route('salary-master.store'), ['employee_id' => $this->hqEmployee->id, 'effective_from' => '2025-07-01',
            'rates' => [$basicId => ['value' => 20000, 'type' => 'amount'], $head->id => ['value' => 1500, 'type' => 'amount']]], self::AJAX)->assertStatus(422)->assertJsonValidationErrors("rates.{$head->id}.value");

        $this->assertSame(1500.0, $this->lines($this->generate($this->fieldEmployee))['Field Kit Allowance'] ?? null);
        $this->assertArrayNotHasKey('Field Kit Allowance', $this->lines($this->generate($this->hqEmployee)));
    }

    public function test_a_formula_rule_for_several_categories_applies_only_to_them(): void
    {
        $other = EmployeeCategory::firstOrCreate(['name' => 'Third Unit'], ['code' => 'TU', 'status' => PayrollConstants::STATUS_ACTIVE]);
        $thirdEmployee = $this->employee('97403', 'Third Headman', $other);
        $treatment = \App\Models\SalaryTreatment::firstOrFail();
        $this->post(route('payroll-components.store'), [
            'code' => 'canteen_cut', 'name' => 'Canteen Cut', 'component_type' => 'deduction', 'salary_treatment_id' => $treatment->id,
            'calculation_type' => 'fixed', 'amount' => 300, 'sequence' => 500, 'is_active' => 1,
            'categories' => [$this->field->id, $this->hq->id],
        ], self::AJAX)->assertOk();
        $rule = PayrollComponent::where('code', 'canteen_cut')->firstOrFail();
        $this->assertSame(collect([$this->field->id, $this->hq->id])->sort()->values()->all(), $rule->categoryIds());

        $this->assertSame(300.0, $this->lines($this->generate($this->fieldEmployee))['Canteen Cut'] ?? null);
        $this->assertSame(300.0, $this->lines($this->generate($this->hqEmployee))['Canteen Cut'] ?? null);
        $this->assertArrayNotHasKey('Canteen Cut', $this->lines($this->generate($thirdEmployee)), 'Not for the third category');
    }

    public function test_the_lists_lock_only_what_the_user_cannot_change(): void
    {
        // Internal: every rule and head can be edited, no lock.
        foreach (['payroll_components', 'salary_heads'] as $table) {
            $html = $this->getJson(route('tables.rows', $table) . '?search=&per_page=500', self::AJAX)->assertOk()->json('html');
            $this->assertStringContainsString('js-sheet-edit', $html, $table);
            $this->assertStringNotContainsString('ti-lock', $html, $table);
        }

        // A category user: the rules for everyone are locked.
        $this->categoryUser($this->field, ['dashboard.view', 'payroll_components.view', 'payroll_components.manage']);
        $html = $this->getJson(route('tables.rows', 'payroll_components') . '?search=&per_page=500', self::AJAX)->assertOk()->json('html');
        $this->assertStringContainsString('ti-lock', $html);
    }

    public function test_a_category_user_manages_only_their_own_heads_and_rules(): void
    {
        // Made by Internal: one HQ-only head (Field never sees it).
        $this->post(route('salary-master.heads.store'), ['name' => 'HQ Only Allowance', 'sequence' => 151, 'add_deduct' => SalaryHead::ADD,
            'is_active' => 1, 'categories' => [$this->hq->id]], self::AJAX)->assertOk();
        $hqHead = SalaryHead::where('name', 'HQ Only Allowance')->firstOrFail();

        $this->categoryUser($this->field, ['dashboard.view', 'salary_master.view', 'salary_heads.view', 'salary_heads.manage',
            'payroll_components.view', 'payroll_components.manage']);
        $this->assertNull(SalaryHead::find($hqHead->id), 'Another category\'s head is not visible');

        // Their own head: always their own category, even when asked for everyone.
        $this->post(route('salary-master.heads.store'), ['name' => 'Field Own Allowance', 'sequence' => 152, 'add_deduct' => SalaryHead::ADD,
            'is_active' => 1, 'categories' => []], self::AJAX)->assertOk();
        $own = SalaryHead::where('name', 'Field Own Allowance')->firstOrFail();
        $this->assertSame([$this->field->id], $own->categoryIds());
        $this->put(route('salary-master.heads.update', $own), ['name' => 'Field Own Allowance 2', 'sequence' => 152, 'add_deduct' => SalaryHead::ADD,
            'is_active' => 1], self::AJAX)->assertOk();

        // A head for everyone (Basic) is the Internal users' to change.
        $basic = SalaryHead::where('code', SalaryHead::BASIC)->firstOrFail();
        $this->putJson(route('salary-master.heads.update', $basic), ['name' => 'Basic Renamed', 'sequence' => 1, 'add_deduct' => SalaryHead::ADD,
            'is_active' => 1], self::AJAX)->assertStatus(403);
        $this->assertNotSame('Basic Renamed', $basic->fresh()->name);
        $this->putJson(route('payroll-components.update', PayrollComponent::shown()->firstOrFail()), [
            'code' => 'x', 'name' => 'Taken', 'component_type' => 'deduction', 'salary_treatment_id' => \App\Models\SalaryTreatment::value('id'),
            'calculation_type' => 'fixed', 'amount' => 1, 'sequence' => 1, 'is_active' => 1,
        ], self::AJAX)->assertStatus(403);
    }
}
