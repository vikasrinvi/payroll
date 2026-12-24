<div class="mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Employees /</span> Salary Master @include('shared.page-help', ['key' => 'salary_master'])</h4>
        <p class="text-muted mb-0">Step 2: set each employee's monthly salary, head by head. For an increment, click <strong>Add Salary</strong>, pick the employee and change the amounts — each changed head's old rate closes automatically the day before.</p>
    </div>
</div>

@php
    $sortHeader = function ($key, $label, $class = '') use ($filters) {
        $active = $filters['sort'] === $key;
        $icon = $active ? ($filters['dir'] === 'asc' ? 'ti-arrow-up' : 'ti-arrow-down') : 'ti-arrows-sort';
        $aria = $active ? ($filters['dir'] === 'asc' ? 'ascending' : 'descending') : 'none';

        return '<th class="' . $class . '" aria-sort="' . $aria . '"><button type="button" class="salary-sort-button' . ($active ? ' is-active' : '') . '" data-salary-sort="' . $key . '">'
            . e($label) . ' <i class="ti ' . $icon . '"></i></button></th>';
    };
@endphp

<div class="card salary-master-card" data-salary-master data-table-url="{{ route('salary-master.table') }}" data-latest-url="{{ url('salary-master/employees/__ID__/latest') }}">
    <div class="card-header">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="mb-1">Employee Salary History</h5>
                <div class="text-muted small">Click an employee to open their salary history. Grey rows have no salary yet.</div>
            </div>
            <button type="button" class="btn btn-primary js-salary-master-add" data-bs-toggle="modal" data-bs-target="#salaryMasterModal">
               <i class="ti ti-plus me-1"></i> Add Salary
           </button>
        </div>
        @include('shared.form-info', ['class' => 'mb-3', 'items' => [['Search', __('field_help.pages.filters.search')], ['Department', __('field_help.pages.filters.department')], ['Salary', __('field_help.pages.salary_master.salary')], ['Employees', __('field_help.pages.salary_master.employees')], ['Rows', __('field_help.pages.filters.rows')]]])
        <form class="row g-2 align-items-end filter-bar" data-salary-filters onsubmit="return false;">
            <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
            <input type="hidden" name="dir" value="{{ $filters['dir'] }}">
            <input type="hidden" name="page" value="{{ $filters['page'] }}">
            <div class="col-md-3">
                <label class="form-label small mb-1" for="salarySearch">Search</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="ti ti-search"></i></span>
                    <input type="search" id="salarySearch" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Name, code, UAN, PF no., department…" autocomplete="off">
                </div>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="salaryDepartment">Department</label>
                <select id="salaryDepartment" name="department[]" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All departments">
                    @foreach($departmentOptions as $id => $name)
                        <option value="{{ $id }}" {{ in_array((int) $id, $filters['department'], true) ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="salaryCategory">Employee Category</label>
                {{-- Always sent, so "nothing picked" means everyone instead of the default category. --}}
                <input type="hidden" name="category[]" value="">
                <select id="salaryCategory" name="category[]" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All categories">
                    @foreach($categoryFilterOptions as $id => $name)
                        <option value="{{ $id }}" {{ in_array((string) $id, $filters['category'], true) ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small mb-1" for="salaryState">Salary</label>
                <select id="salaryState" name="salary[]" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All">
                    <option value="set" {{ in_array('set', $filters['salary'], true) ? 'selected' : '' }}>Salary set</option>
                    <option value="missing" {{ in_array('missing', $filters['salary'], true) ? 'selected' : '' }}>Salary not set</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="salaryEmployeeStatus">Employees</label>
                {{-- Always sent, so "nothing picked" means everyone instead of the default "Working". --}}
                <input type="hidden" name="status[]" value="">
                <select id="salaryEmployeeStatus" name="status[]" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All employees">
                    <option value="working" {{ in_array('working', $filters['status'], true) ? 'selected' : '' }}>Working</option>
                    <option value="separated" {{ in_array('separated', $filters['status'], true) ? 'selected' : '' }}>Inactive (separated)</option>
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small mb-1" for="salaryPerPage">Rows</label>
                <select id="salaryPerPage" name="per_page" class="form-select form-select-sm">
                    @foreach($perPageOptions as $size)
                        <option value="{{ $size }}" {{ $filters['per_page'] === $size ? 'selected' : '' }}>{{ $size }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-sm btn-label-secondary w-100" data-salary-reset title="Clear search and filters">Clear</button>
            </div>
        </form>
    </div>
    <div class="table-responsive salary-master-table-wrap table-fixed-height">
        <table class="table align-middle mb-0 salary-master-table">
            <thead>
                <tr>
                    <th style="width: 2.5rem"></th>
                    {!! $sortHeader('serial', 'Sr. No.') !!}
                    {!! $sortHeader('name', 'Employee') !!}
                    {!! $sortHeader('department', 'Department') !!}
                    {!! $sortHeader('gross', 'Current Salary') !!}
                    {!! $sortHeader('effective_from', 'Effective From') !!}
                    {!! $sortHeader('history', 'History', 'text-center') !!}
                </tr>
            </thead>
            {!! $tableHtml !!}
        </table>
    </div>
</div>

@if($headsTable)
<div class="mt-4" id="salaryHeads">
    <p class="text-muted small mb-2">Every head is in the Add Salary form with its own history. Gross = all Add heads. Heads marked “Other” go into Other (Add heads) or Other Expense (Deduct heads) in reports, paysheet and payslip; Salary Master still shows their own name.</p>
    @include('shared.server-table', ['table' => $headsTable])
</div>
@endif

@component('shared.modal-shell', ['modalId' => 'salaryMasterModal', 'dialogClass' => 'modal-xl modal-simple modal-dialog-centered'])
    <div class="text-center mb-4">
        <h3 class="mb-2" data-salary-modal-title>Add Salary</h3>
        <p class="text-muted mb-0">Enter each head as an amount or a % of Basic. Only the heads you change get a new entry from the date; the others keep their history. Leave a head empty to stop it from that date.</p>
    </div>
    @include('shared.form-info', ['class' => 'mb-3', 'items' => [['Employee', __('field_help.pages.salary_master.employee')], ['Effective From', __('field_help.pages.salary_master.effective_from')], ['Income Tax / TDS', __('field_help.pages.salary_master.tds')], ['Gross', __('field_help.pages.salary_master.gross')], ['PF', __('field_help.pages.salary_master.pf')], ['PF type', __('field_help.pages.salary_master.pf_type')], ['ESIC', __('field_help.pages.salary_master.esic')]]])
    <form method="POST" action="{{ route('salary-master.store') }}" data-store-action="{{ route('salary-master.store') }}" data-ajax-form data-common-modal-form data-salary-master-form class="row g-3">
        @csrf
        <input type="hidden" name="_method" value="POST" data-method-field>

        <div class="col-md-5">
            <label class="form-label">Employee</label>
            <select name="employee_id" class="form-select js-common-select" required data-salary-employee-select {{ \App\Support\EmployeePicker::attributes() }}>
                <option value="">Select Employee</option>
                @foreach($employeeOptions as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Effective From <span class="text-muted small" data-salary-from-note>(all heads)</span></label>
            {{-- Needed for the first salary; later only for a changed head that has no date of its own. --}}
            <input type="date" name="effective_from" class="form-control" min="2000-01-01" max="{{ now()->addYears(2)->toDateString() }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">Income Tax / TDS</label>
            <select name="income_tax_applicable" class="form-select" title="Tax by slab">
                <option value="0">No</option>
                <option value="1">Yes</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Gross <span class="text-muted small">(auto)</span></label>
            {{-- Not saved: always the total of the Add heads. --}}
            <input type="text" class="form-control bg-body-secondary fw-semibold" readonly tabindex="-1" value="0.00" data-salary-gross title="Total of the Add heads">
        </div>
        <div class="col-12">
            <div class="alert alert-info small mb-0 d-none" data-salary-employee-hint role="status"></div>
        </div>

        {{-- Full-month estimate of this salary. --}}
        <div class="col-12">
            <div class="border rounded px-3 py-2 d-flex flex-wrap gap-4 salary-master-indicator"
                data-salary-indicator
                data-pf-ceiling="{{ $currentPfRule ? (float) $currentPfRule->wage_ceiling : 25000 }}"
                data-pf-rate="{{ $currentPfRule ? (float) $currentPfRule->employee_rate : 0.12 }}"
                data-esic-ceiling="{{ $currentEsicRule ? (float) $currentEsicRule->wage_ceiling : 21000 }}"
                data-esic-rate="{{ $currentEsicRule ? (float) $currentEsicRule->employee_rate : 0.0075 }}">
                <div><div class="small text-muted">Gross</div><strong data-salary-indicator-gross>0.00</strong></div>
                <div><div class="small text-muted">Deduct heads</div><strong data-salary-indicator-deduction>0.00</strong></div>
                <div><div class="small text-muted">PF wage</div><strong data-salary-indicator-pf-wage>0.00</strong></div>
                <div><div class="small text-muted">Employee PF</div><strong data-salary-indicator-pf>0.00</strong></div>
                <div><div class="small text-muted">ESIC</div><strong data-salary-indicator-esic>0.00</strong></div>
                <div><div class="small text-muted">Indicative net</div><strong data-salary-indicator-net>0.00</strong></div>
                <div class="small text-muted ms-auto align-self-center" style="max-width: 22rem">Full-month estimate; the actual salary depends on joining date, attendance and leave.</div>
            </div>
        </div>

        <div class="col-12">
            {{-- Every head on its own row with its own date; an empty date = Effective From above. --}}
            <div class="table-responsive border rounded" data-no-required-star>
                <table class="table table-sm align-middle mb-0 salary-rate-form-table">
                    <thead class="table-light">
                        <tr>
                            <th>Head</th>
                            <th class="text-end" style="width: 15rem">Now</th>
                            <th style="width: 12rem">New amount / %</th>
                            <th style="width: 9rem">₹ / %</th>
                            <th style="width: 11rem">Effective From</th>
                        </tr>
                    </thead>
                            <tbody>
                                @foreach($formHeads as $head)
                                    @php($isBasic = $head->code === $basicHeadCode)
                                    @if($loop->first || $formHeads[$loop->index - 1]->add_deduct !== $head->add_deduct)
                                        <tr class="table-light"><td colspan="5" class="small fw-semibold text-uppercase">{{ $head->isAdd() ? 'Add (makes the gross)' : 'Deduct' }}</td></tr>
                                    @endif
                                    <tr data-rate-row="{{ $head->id }}">
                                        <td class="text-truncate" style="max-width: 16rem" title="{{ $head->name }}">{{ $head->name }}@if($isBasic) <span class="text-danger">*</span>@endif</td>
                                        <td class="text-end small text-muted text-nowrap" data-rate-current>-</td>
                                        <td>
                                            <input type="number" step="0.01" min="0" name="rates[{{ $head->id }}][value]" class="form-control form-control-sm" placeholder="0"
                                                data-rate-input data-head-code="{{ $head->code }}" data-add="{{ $head->isAdd() ? 1 : 0 }}" @if($isBasic) required @endif>
                                        </td>
                                        <td>
                                            @if($isBasic)
                                                <input type="hidden" name="rates[{{ $head->id }}][type]" value="amount"><span class="small text-muted">₹</span>
                                            @else
                                                <select name="rates[{{ $head->id }}][type]" class="form-select form-select-sm" data-rate-type title="Amount or % of Basic">
                                                    <option value="amount">₹</option>
                                                    <option value="percent">% of Basic</option>
                                                </select>
                                            @endif
                                        </td>
                                        <td><input type="date" name="rates[{{ $head->id }}][from]" class="form-control form-control-sm" data-rate-from title="Empty = Effective From above" min="2000-01-01" max="{{ now()->addYears(2)->toDateString() }}"></td>
                                    </tr>
                                @endforeach
                    </tbody>
                </table>
            </div>
            <div class="form-text">Change only the heads that change and give each its date (empty = Effective From above). Effective From above is needed for the first salary. Leave a head empty to stop it from its date.</div>
        </div>

        {{-- PF / ESIC are set on the employee (Employees → PF / ESIC); shown here, not changed here. --}}
        <div class="col-12">
            <div class="alert alert-info small mb-0 py-2"><i class="ti ti-info-circle me-1"></i>PF and ESIC come from the employee. To change them, edit the employee (Employees → PF / ESIC). A Fixed TDS above 0 is cut instead of the tax slab.</div>
        </div>
                <div class="col-md-3">
                    <label class="form-label">PF</label>
                    <select name="pf_applicable" class="form-select" data-from-employee tabindex="-1" disabled>
                        <option value="1">Yes</option>
                        <option value="0">No</option>
                    </select>
                </div>
                <div class="col-md-6" data-pf-rule-box>
                    <label class="form-label">PF type</label>
                    <select name="pf_rule_id" class="form-select" data-pf-rule-select data-from-employee tabindex="-1" disabled data-default="{{ optional($defaultPfRule)->id }}">
                        @foreach($pfRules as $rule)
                            <option value="{{ $rule->id }}"
                                data-ceiling="{{ (float) $rule->wage_ceiling }}"
                                data-rate="{{ (float) $rule->employee_rate }}"
                                data-employer-rate="{{ (float) $rule->employer_rate }}"
                                {{ optional($defaultPfRule)->id === $rule->id ? 'selected' : '' }}>{{ $rule->pfLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">ESIC</label>
                    <select name="esic_applicable" class="form-select" data-from-employee tabindex="-1" disabled>
                        <option value="1">Yes</option>
                        <option value="0">No</option>
                    </select>
                </div>

        <div class="col-12 text-center mt-4">
            <button type="submit" class="btn btn-primary me-sm-3 me-1">Save Salary</button>
            <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
        </div>
    </form>
@endcomponent

@include('shared.form-modal', [
    'modalId' => 'salaryRateModal',
    'title' => 'Edit Salary Rate',
    'storeAction' => route('salary-master.index'),
    'fields' => config('payroll.forms.salary_rate'),
])
@include('shared.form-modal', [
    'modalId' => 'salaryHeadModal',
    'title' => 'Add Salary Head',
    'storeAction' => route('salary-master.heads.store'),
    'fields' => config('payroll.forms.salary_head'),
    'selectOptions' => ['add_deduct' => $addDeductOptions, 'employee_categories' => $employeeCategoryOptions],
])
