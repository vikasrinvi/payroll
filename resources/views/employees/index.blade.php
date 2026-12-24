<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Employees /</span> Master Sheet @include('shared.page-help', ['key' => 'employees'])</h4>
        <p class="text-muted mb-0">Step 1: add every employee here. Then set their salary in <a href="{{ route('salary-master.index') }}" data-ajax-link>Salary Master</a>. To give an employee their own login use <i class="ti ti-dots-vertical"></i> → <strong>Create Login</strong>.</p>
    </div>
    {{-- Many employees at once in one sheet (its own permission: Quick Employee). --}}
    @permission('quick_employee.view')
        <a href="{{ route('employees.quick') }}" data-ajax-link class="btn btn-label-primary flex-shrink-0">
            <i class="ti ti-bolt me-1"></i> Quick Employee
        </a>
    @endpermission
</div>

@permission('employees.delete')
    {{-- Tick employees in the list (kept while paging / searching), then delete them together. --}}
    <form method="POST" action="{{ route('employees.bulk-delete') }}" data-ajax-form data-employee-bulk
          class="alert alert-secondary d-flex flex-wrap align-items-center gap-2 py-2 mb-3"
          data-confirm-title="Delete the ticked employees?"
          data-confirm="Only employees with no salary, loan, Full &amp; Final or login are deleted; the others are left as they are and named, so you can mark them Separated."
          data-confirm-irreversible data-confirm-button="Delete">
        @csrf
        <span data-employee-bulk-ids></span>
        <input type="hidden" name="table" value="" data-employee-bulk-table>
        <input type="hidden" name="all_matching" value="" data-employee-bulk-all-matching>
        <i class="ti ti-checkbox"></i> <strong data-employee-bulk-count>Tick employees in the list to delete them together</strong>
        {{-- Shown when a whole page is ticked and more match the search / filters (e.g. a department). --}}
        <button type="button" class="btn btn-sm btn-link px-1 d-none" data-employee-bulk-all></button>
        <button type="button" class="btn btn-sm btn-label-secondary d-none" data-employee-bulk-clear>Untick all</button>
        <button type="submit" class="btn btn-sm btn-danger ms-auto" data-employee-bulk-submit disabled><i class="ti ti-trash me-1"></i> Delete ticked</button>
    </form>
@endpermission

{{-- Each category's PF / ESIC switch: the form locks PF / ESIC to "No" for a category that has them off. --}}
<script type="application/json" data-category-switches>@json($categorySwitchMap)</script>

@include('shared.server-table', ['table' => $employeesTable])

@include('shared.form-modal', [
    'modalId' => $tableConfig['modal_id'],
    'title' => 'Add Employee',
    'storeAction' => route('employees.store'),
    'fields' => $formFields,
    'size' => 'modal-xl',
    'selectOptions' => ['departments' => $departments, 'designations' => $designations, 'grades' => $grades, 'employee_categories' => $employeeCategories, 'reporting_to' => $reportingTo, 'weekly_off' => $weeklyOff, 'pf_rules' => $pfRules, 'esic_options' => $esicOptions],
])

@permission('organization.manage')
    @include('shared.quick-add-modal', [
        'type' => 'department',
        'title' => __('messages.quick_add.department_title'),
        'hint' => __('messages.quick_add.hint'),
        'action' => route('departments.store'),
        'fields' => config('payroll.forms.department'),
    ])
    @include('shared.quick-add-modal', [
        'type' => 'designation',
        'title' => __('messages.quick_add.designation_title'),
        'hint' => __('messages.quick_add.hint'),
        'action' => route('designations.store'),
        'fields' => config('payroll.forms.designation'),
    ])
    @include('shared.quick-add-modal', [
        'type' => 'grade',
        'title' => 'Add Grade',
        'hint' => __('messages.quick_add.hint'),
        'action' => route('grades.store'),
        'fields' => config('payroll.forms.grade'),
    ])
    @include('shared.quick-add-modal', [
        'type' => 'employee_category',
        'title' => 'Add Category',
        'hint' => __('messages.quick_add.hint'),
        'action' => route('employee-categories.store'),
        'fields' => config('payroll.forms.employee_category'),
    ])
@endpermission

@component('shared.modal-shell', ['modalId' => 'employeeLoginModal', 'dialogClass' => 'modal-md modal-simple modal-dialog-centered'])
    <div class="text-center mb-4">
        <h3 class="mb-2">Create Employee Login</h3>
        <p class="text-muted mb-0" id="employeeLoginHelp">{{ config('payroll.employee_login.password_help') }}</p>
    </div>
    <form id="employeeLoginForm" method="POST" action="#" data-ajax-form>
        @csrf
        <div class="mb-3">
            <label class="form-label">Employee</label>
            <input type="text" class="form-control" id="employeeLoginName" readonly>
        </div>
        <div class="mb-3">
            <label class="form-label">Login Email</label>
            <input type="email" class="form-control" id="employeeLoginEmail" readonly>
        </div>
        {{-- Only the roles of the employee's own category (Internal when they have none): see public/js/employee-sheet.js. --}}
        <div class="mb-3">
            <label class="form-label">Role <span class="text-danger">*</span></label>
            <select name="role_id" class="form-select" id="employeeLoginRole" required>
                <option value="">Select a role</option>
                @foreach($loginRoles as $role)
                    <option value="{{ $role->id }}" data-parent="{{ $role->groupKey() }}"
                        @if($role->code === config('payroll.employee_login.default_role') || \Illuminate\Support\Str::endsWith($role->code, '_' . config('payroll.employee_login.default_role'))) data-default @endif>{{ $role->name }}</option>
                @endforeach
            </select>
            <div class="form-text" id="employeeLoginRoleHelp"></div>
        </div>
        <div class="mb-3">
            <label class="form-label">Password</label>
            <input name="password" type="password" class="form-control" required minlength="8" autocomplete="new-password">
        </div>
        <div class="mb-4">
            <label class="form-label">Confirm Password</label>
            <input name="password_confirmation" type="password" class="form-control" required>
        </div>
        <div class="text-center">
            <button class="btn btn-primary me-sm-3 me-1" type="submit">Create Login</button>
            <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
        </div>
    </form>
@endcomponent
