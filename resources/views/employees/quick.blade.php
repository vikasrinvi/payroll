@php
    $canManage = $can('quick_employee.manage');
    $required = ['employee_code', 'name', 'joining_date', 'employee_category_id'];
    // Selects that may be left empty (shown as "-"); the others always have a value.
    $noEmpty = ['esic_applicable', 'payment_mode'];
    $placeholders = ['pf_rule_id' => 'No PF', 'designation' => '-', 'department_id' => '-', 'employee_category_id' => '-', 'grade_id' => '-', 'gender' => '-'];
    $value = function ($record, string $field) {
        $value = $record[$field] ?? '';

        return $value === null ? '' : (string) $value;
    };
    // One box of the sheet: a select, a date or a text / number input, remembering its value to see changes.
    $cell = function (string $field, array $column, string $current, string $label) use ($options, $noEmpty, $placeholders, $canManage) {
        [$heading, $kind] = $column;
        // A select with no empty choice (ESIC, Payment) and nothing saved shows its first choice: that is the
        // value to compare with, or the row would count as changed as soon as the sheet opens.
        if ($current === '' && strpos($kind, 'select:') === 0 && in_array($field, $noEmpty, true)) {
            $current = (string) (array_key_first($options[substr($kind, 7)] ?? []) ?? '');
        }
        $common ='data-qe-field="' . e($field) . '" data-original="' . e($current) . '" aria-label="' . e($heading . ' of ' . $label) . '"' . ($canManage ? '' : ' disabled');
        if (strpos($kind, 'select:') === 0) {
            $html = '<select class="form-select form-select-sm quick-employee-input" ' . $common . '>';
            if (! in_array($field, $noEmpty, true)) {
                $html .= '<option value="">' . e($placeholders[$field] ?? '-') . '</option>';
            }
            $choices = $options[substr($kind, 7)] ?? [];
            // A value no longer in the list stays as it is: an old designation by its title, a removed
            // category / grade / department marked so it can be picked again (saving the row needs a live one).
            if ($current !== '' && ! array_key_exists($current, $choices)) {
                $choices = [$current => $field === 'designation' ? $current : 'Removed (pick another)'] + $choices;
            }
            foreach ($choices as $key => $text) {
                $html .= '<option value="' . e($key) . '"' . ((string) $key === $current ? ' selected' : '') . '>' . e($text) . '</option>';
            }

            return new \Illuminate\Support\HtmlString($html . '</select>');
        }
        $type = $kind === 'date' ? 'date' : ($kind === 'number' ? 'number' : 'text');

        return new \Illuminate\Support\HtmlString('<input type="' . $type . '" class="form-control form-control-sm quick-employee-input" value="' . e($current) . '" ' . ($type === 'number' ? 'min="0.01" step="0.01" ' : '') . $common . '>');
    };
@endphp
<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><a href="{{ route('employees.index') }}" data-ajax-link class="text-muted fw-light">Employees</a> <span class="text-muted fw-light">/</span> Quick Employee @include('shared.page-help', ['key' => 'quick_employee'])</h4>
        <p class="text-muted mb-0">Every working employee in one sheet. Change any box, or press <strong>Add row</strong> and fill the green row to add an employee, then press <strong>Save</strong>. Every row is checked like the <a href="{{ route('employees.index') }}" data-ajax-link>Employees</a> form; if one row is wrong nothing is saved and that row is named. Address, status and login are changed in the Employees form.</p>
    </div>
</div>

{{-- Each category's PF / ESIC switch: a row's PF / ESIC show "No" (locked) for a category that has them off. --}}
<script type="application/json" data-category-switches>@json($categorySwitchMap)</script>

<div class="card" data-quick-employee>
    <div class="card-header">
        <div class="d-flex flex-wrap gap-2 align-items-end filter-bar">
            <div>
                <label class="form-label small mb-1" for="quickEmployeeSearch">Search</label>
                <input type="search" id="quickEmployeeSearch" class="form-control form-control-sm" placeholder="Name or code" data-qe-search autocomplete="off">
            </div>
            <div>
                <label class="form-label small mb-1" for="quickEmployeeCodeFrom">Emp. Code</label>
                <div class="input-group input-group-sm flex-nowrap" title="Only employees whose code is in this range. Leave From or To empty for the first / last employee.">
                    <input type="text" id="quickEmployeeCodeFrom" class="form-control" style="width: 6rem;" placeholder="From" data-qe-code-from autocomplete="off" aria-label="Emp. Code from">
                    <input type="text" class="form-control" style="width: 6rem;" placeholder="To" data-qe-code-to autocomplete="off" aria-label="Emp. Code to">
                </div>
            </div>
            <div class="quick-employee-category">
                <label class="form-label small mb-1" for="quickEmployeeCategory">Employee Category</label>
                <select id="quickEmployeeCategory" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All categories" data-qe-category>
                    {{-- Opens with the default category (Office Staff) picked; Clear shows everyone. --}}
                    @php $defaultCategory = $categoryFilterDefault; @endphp
                    @foreach($categories as $categoryKey => $categoryLabel)
                        <option value="{{ $categoryKey }}" @if((string) $categoryKey === $defaultCategory) selected @endif>{{ $categoryLabel }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" class="btn btn-sm btn-label-secondary" data-qe-clear disabled title="Clear search and filters"><i class="ti ti-filter-off me-1"></i> Clear</button>
            {{-- Which columns are shown, one by one or a whole group (remembered in this browser); Code, Name and Joining Date always. --}}
            <div class="dropdown">
                <button type="button" class="btn btn-sm btn-label-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                    <i class="ti ti-columns me-1"></i> Columns
                </button>
                <div class="dropdown-menu p-3 quick-employee-columns">
                    @foreach($groups as $group => $groupLabel)
                        <label class="form-check mb-1 fw-semibold">
                            <input type="checkbox" class="form-check-input" value="{{ $group }}" data-qe-group checked>
                            <span class="form-check-label">{{ $groupLabel }}</span>
                        </label>
                        <div class="ps-4 mb-2">
                            @foreach($columns as $field => [$heading, $kind, $columnGroup])
                                @continue($columnGroup !== $group)
                                <label class="form-check mb-1">
                                    <input type="checkbox" class="form-check-input" value="{{ $field }}" data-qe-column-toggle data-group="{{ $group }}" checked @if(in_array($field, $required, true)) disabled title="Always shown" @endif>
                                    <span class="form-check-label">{{ $heading }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="ms-md-auto d-flex flex-wrap gap-2 align-items-center">
                <div class="small text-muted" data-qe-changed>No changes yet</div>
                @if($canManage)
                    <button type="button" class="btn btn-sm btn-label-success" data-qe-add><i class="ti ti-plus me-1"></i> Add row</button>
                    <button type="submit" form="quickEmployeeForm" class="btn btn-sm btn-primary" data-qe-save disabled>
                        <i class="ti ti-device-floppy me-1"></i> Save
                    </button>
                @endif
            </div>
        </div>
    </div>

    <form id="quickEmployeeForm" method="POST" action="{{ route('employees.quick.save') }}" data-ajax-form data-quick-employee-form data-no-validate>
        @csrf
        <input type="hidden" name="rows_json" value="" data-qe-json>
        <div class="table-responsive quick-salary-wrap table-fixed-height">
            <table data-sortable class="table table-sm table-bordered align-middle mb-0 quick-salary-table quick-employee-table">
                <thead>
                    <tr>
                        <th class="quick-salary-employee">Employee</th>
                        @foreach($columns as $field => [$heading, $kind, $group])
                            <th class="text-nowrap" data-qe-col="{{ $group }}" data-qe-column="{{ $field }}">{{ $heading }}@if(in_array($field, $required, true)) <span class="text-danger">*</span>@endif</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($employees as $employee)
                        @php
                            $record = $employee->formRecord();
                        @endphp
                        <tr data-qe-row="{{ $employee->id }}" data-code="{{ $employee->employee_code }}" data-search="{{ strtolower($employee->employee_code . ' ' . $employee->name . ' ' . $employee->designation) }}"
                            data-category="{{ $employee->filter_category_key }}">
                            <td class="quick-salary-employee text-nowrap" title="{{ $employee->name }} · {{ $employee->employee_code }}">
                                <span class="text-muted me-1" data-serial data-serial-dot></span><span class="fw-medium">{{ $employee->name }}</span>
                                <span class="small text-muted ms-1">{{ $employee->employee_code }}</span>
                            </td>
                            @foreach($columns as $field => $column)
                                <td data-qe-col="{{ $column[2] }}" data-qe-column="{{ $field }}">{{ $cell($field, $column, $value($record, $field), $employee->name) }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ 1 + count($columns) }}" class="text-center text-muted py-5">No working employee.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
    {{-- A new employee's row: put in the sheet only when Add row is pressed. --}}
    @if($canManage)
        <template data-qe-template>
            <tr class="quick-employee-new" data-qe-row="new-0" data-search="" data-category="">
                <td class="quick-salary-employee text-nowrap"><span class="badge bg-label-success">New</span> <span class="small text-muted">fill to add</span></td>
                @foreach($columns as $field => $column)
                    <td data-qe-col="{{ $column[2] }}" data-qe-column="{{ $field }}">{{ $cell($field, $column, $value($newRecord, $field), 'new employee') }}</td>
                @endforeach
            </tr>
        </template>
    @endif
    <div class="card-footer small text-muted" data-qe-count></div>
</div>
