@php
    $categories = collect($datasets)->groupBy('category');
    $employeeOptions = $employees->map(function ($employee) {
        return ['id' => $employee->id, 'text' => $employee->name . ' (' . $employee->employee_code . ')' . ($employee->status === \App\Support\PayrollConstants::EMPLOYEE_SEPARATED ? ' · Separated' : '')];
    });
@endphp

<div class="report-builder" data-report-builder-v2
     data-preview-url="{{ route('payroll-reports.preview') }}"
     data-export-url="{{ route('payroll-reports.export') }}"
     data-template-url="{{ route('payroll-reports.templates.store') }}"
     data-page-url="{{ route('payroll-reports.index') }}">
    <script type="application/json" id="reportDatasets">@json($datasets)</script>
    <script type="application/json" id="reportParams">@json($params)</script>
    <script type="application/json" id="reportDefaults">@json($defaults)</script>

    <div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
        <div>
            <h4 class="mb-1"><span class="text-muted fw-light">Payroll /</span> Reports @include('shared.page-help', ['key' => 'reports'])</h4>
            <p class="text-muted mb-0">Any payroll report in a few clicks. Pick a ready report or build your own, check it on screen, then download Excel, CSV or PDF, or print it.</p>
        </div>
        @permission('payroll_reports.sql')
            <a href="{{ route('payroll-reports.sql') }}" data-ajax-link class="btn btn-label-primary"><i class="ti ti-database-search me-1"></i> SQL Query</a>
        @endpermission
    </div>

    {{-- Ready-made reports --}}
    @php
        $selectedQuick = $activeQuick ? $quickReports[$activeQuick] : null;
        $selectedName = $selectedQuick ? $selectedQuick['name'] : optional($activeTemplate)->name;
        $selectedDescription = $selectedQuick ? $selectedQuick['description'] : ($activeTemplate ? __('reports.saved_report_by', ['name' => optional($activeTemplate->creator)->name ?: __('reports.someone')]) : null);
    @endphp
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2">
            <div>
                <h5 class="mb-0">Ready reports</h5>
                <small class="text-muted">One click — the report opens below with the right month already chosen.</small>
            </div>
            <div class="quick-report-search">
                <i class="ti ti-search"></i>
                <input type="search" class="form-control form-control-sm" placeholder="Find a report…" aria-label="Find a ready report" data-quick-filter>
            </div>
        </div>
        <div class="card-body pt-2">
            <div class="quick-report-scroll" data-quick-scroll>
                <div class="quick-report-grid" role="list">
                    @foreach($quickReports as $key => $quick)
                        @php $isActive = $activeQuick === $key; @endphp
                        <a href="{{ route('payroll-reports.index', ['quick' => $key]) }}" data-ajax-link role="listitem"
                           class="quick-report-card {{ $isActive ? 'is-active' : '' }}" @if($isActive) aria-current="true" @endif
                           data-quick-card data-search="{{ strtolower($quick['name'] . ' ' . $quick['description']) }}" title="{{ $quick['description'] }}">
                            <span class="quick-report-icon"><i class="{{ $quick['icon'] }}"></i></span>
                            <span class="quick-report-text">
                                <strong>{{ $quick['name'] }}</strong>
                                <small>{{ $quick['description'] }}</small>
                            </span>
                            @if($isActive)
                                <span class="quick-report-check" aria-hidden="true"><i class="ti ti-check"></i></span>
                            @endif
                        </a>
                    @endforeach
                </div>
                <div class="text-muted small py-3 text-center d-none" data-quick-empty>No ready report matches. Build your own below.</div>
            </div>

            @if($selectedName)
                <div class="report-selected" data-report-selected>
                    <i class="ti ti-circle-check-filled"></i>
                    <div class="flex-grow-1">
                        <div><span class="text-muted">Selected:</span> <strong>{{ $selectedName }}</strong> <span class="badge bg-label-warning ms-1 d-none" data-report-modified>changed</span></div>
                        <small class="text-muted">{{ $selectedDescription }}</small>
                    </div>
                    <a href="{{ route('payroll-reports.index') }}" data-ajax-link class="btn btn-sm btn-label-secondary">
                        <i class="ti ti-x me-1"></i> Clear selection
                    </a>
                </div>
            @endif

            <div class="mt-3" data-report-templates>
                @include('payroll.reports-templates', ['templates' => $templates, 'activeTemplate' => $activeTemplate])
            </div>
        </div>
    </div>

    {{-- Builder --}}
    <form class="card mb-4 filter-bar" id="reportForm" onsubmit="return false;" autocomplete="off">
        <div class="card-header pb-0">
            <h5 class="mb-0">Build a report</h5>
            @include('shared.form-info', ['items' => [['Which report?', __('field_help.pages.reports.which')], ['For which period and which employees?', __('field_help.pages.reports.period')], ['Which columns?', __('field_help.pages.reports.columns')], ['Total by', __('field_help.pages.reports.total_by')], ['Search in report', __('field_help.pages.reports.search')], ['Report title (optional)', __('field_help.pages.reports.title')], ['Rows per page on screen', __('field_help.pages.reports.rows')], ['Report name', __('field_help.pages.reports.name')]]])
            <small class="text-muted">Change anything below — the report updates by itself after the first run.</small>
        </div>
        <div class="card-body">
            <input type="hidden" name="page" value="1">
            <input type="hidden" name="sort_by" value="{{ $params['sort_by'] }}">
            <input type="hidden" name="sort_dir" value="{{ $params['sort_dir'] }}">

            <div class="report-step">
                <div class="report-step-number">1</div>
                <div class="report-step-body">
                    <label class="form-label fw-medium" for="reportDataset">Which report?</label>
                    <div class="row g-3 align-items-start">
                        <div class="col-lg-5">
                            <select class="form-select" id="reportDataset" name="dataset">
                                @foreach($categories as $category => $items)
                                    <optgroup label="{{ $category }}">
                                        @foreach($items as $dataset)
                                            <option value="{{ $dataset['key'] }}" {{ $params['dataset'] === $dataset['key'] ? 'selected' : '' }}>{{ $dataset['label'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-7">
                            <div class="report-dataset-help"><i class="ti ti-info-circle me-1"></i><span data-dataset-description></span></div>
                        </div>
                        {{-- Salary Register only: the usual table, or the Paysheet's own layout (every month on one sheet). --}}
                        <div class="col-12" data-only-dataset="{{ $reportPaysheetDataset }}">
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <span class="small fw-medium">Show as</span>
                                <div class="btn-group btn-group-sm report-layout-switch" role="group" aria-label="Show as">
                                    <input type="radio" class="btn-check" name="layout" id="reportLayoutTable" value="table" {{ $params['layout'] !== 'paysheet' ? 'checked' : '' }} data-report-layout>
                                    <label class="btn btn-outline-primary" for="reportLayoutTable"><i class="ti ti-table me-1"></i> Table</label>
                                    <input type="radio" class="btn-check" name="layout" id="reportLayoutPaysheet" value="paysheet" {{ $params['layout'] === 'paysheet' ? 'checked' : '' }} data-report-layout>
                                    <label class="btn btn-outline-primary" for="reportLayoutPaysheet"><i class="ti ti-file-spreadsheet me-1"></i> Paysheet</label>
                                </div>
                                <div class="form-check form-switch mb-0" data-paysheet-only>
                                    <input type="hidden" name="paysheet_details" value="0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="reportPaysheetDetails" name="paysheet_details" value="1" {{ $params['paysheet_details'] ? 'checked' : '' }}>
                                    <label class="form-check-label small" for="reportPaysheetDetails">Paysheet details (a column for every head)</label>
                                </div>
                            </div>
                            <div class="form-text" data-paysheet-only>Same layout as the Paysheet page, for every month from "From" to "To": the month and year stand where SL No. is, and each employee's months come one under the other. Columns are picked on the sheet; the filters, conditions and search below still apply.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="report-step">
                <div class="report-step-number">2</div>
                <div class="report-step-body">
                    <label class="form-label fw-medium">For which period and which employees?</label>
                    <div class="row g-3">
                        <div class="col-6 col-md-3" data-period="month_range">
                            <label class="form-label small" for="reportMonthFrom">From month</label>
                            <input type="month" class="form-control" id="reportMonthFrom" name="month_from" value="{{ $params['month_from'] }}">
                        </div>
                        <div class="col-6 col-md-3" data-period="month_range">
                            <label class="form-label small" for="reportMonthTo">To month</label>
                            <input type="month" class="form-control" id="reportMonthTo" name="month_to" value="{{ $params['month_to'] }}">
                        </div>
                        <div class="col-6 col-md-3" data-period="upto_month">
                            <label class="form-label small" for="reportUptoMonth">Up to month</label>
                            <input type="month" class="form-control" id="reportUptoMonth" name="month_to" value="{{ $params['month_to'] }}">
                        </div>
                        <div class="col-6 col-md-3" data-period="year">
                            <label class="form-label small" for="reportYear">Year</label>
                            <input type="number" class="form-control" id="reportYear" name="year" min="2000" max="2100" value="{{ $params['year'] }}">
                        </div>
                        <div class="col-6 col-md-3" data-period="date_range">
                            <label class="form-label small" for="reportDateFrom"><span data-period-label>From</span> — from</label>
                            <input type="date" class="form-control" id="reportDateFrom" name="date_from" value="{{ $params['date_from'] }}">
                        </div>
                        <div class="col-6 col-md-3" data-period="date_range">
                            <label class="form-label small" for="reportDateTo">to</label>
                            <input type="date" class="form-control" id="reportDateTo" name="date_to" value="{{ $params['date_to'] }}">
                        </div>
                        <div class="col-6 col-md-3" data-period="as_on">
                            <label class="form-label small" for="reportAsOn">As on date</label>
                            <input type="date" class="form-control" id="reportAsOn" name="as_on" value="{{ $params['as_on'] }}">
                        </div>
                        <div class="col-12 col-md-6 col-xl-3" data-filter="department">
                            <label class="form-label small" for="reportDepartments">Department</label>
                            <select class="form-select js-report-select" id="reportDepartments" name="departments[]" multiple data-placeholder="All departments">
                                @foreach($departments as $id => $name)
                                    <option value="{{ $id }}" {{ in_array($id, $params['departments'], true) ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-xl-3" data-filter="category">
                            <label class="form-label small" for="reportCategories">Employee Category</label>
                            <select class="form-select js-report-select" id="reportCategories" name="categories[]" multiple data-placeholder="All categories">
                                @foreach($categoryFilterOptions as $id => $name)
                                    <option value="{{ $id }}" {{ in_array((string) $id, $params['categories'], true) ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-xl-3" data-filter="employee">
                            <label class="form-label small" for="reportEmployees">Employee</label>
                            <select class="form-select js-report-select" id="reportEmployees" name="employees[]" multiple data-placeholder="All employees" {{ \App\Support\EmployeePicker::attributes('#reportCategories') }}>
                                @foreach($employeeOptions as $option)
                                    <option value="{{ $option['id'] }}" {{ in_array($option['id'], $params['employees'], true) ? 'selected' : '' }}>{{ $option['text'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        @php
                            // Several options can be picked in each of these; none picked = all (or the report's default).
                            $flagPicked = function ($value, $option) {
                                return (string) $value === (string) $option;
                            };
                            $statusPicked = $params['employee_status'] === 'all' ? ['working', 'separated'] : array_filter([$params['employee_status']]);
                        @endphp
                        <div class="col-6 col-md-3 col-xl-2" data-filter="employee_status">
                            <label class="form-label small" for="reportEmployeeStatus">Employees</label>
                            <select class="form-select js-report-select" id="reportEmployeeStatus" name="employee_status[]" multiple data-placeholder="Default">
                                <option value="working" {{ in_array('working', $statusPicked, true) ? 'selected' : '' }}>Working</option>
                                <option value="separated" {{ in_array('separated', $statusPicked, true) ? 'selected' : '' }}>Inactive (separated)</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3 col-xl-2" data-filter="salary_status">
                            <label class="form-label small" for="reportSalaryStatus">Salary status</label>
                            <select class="form-select js-report-select" id="reportSalaryStatus" name="salary_status[]" multiple data-placeholder="All">
                                <option value="draft" {{ $flagPicked($params['salary_status'], 'draft') ? 'selected' : '' }}>Draft (not transferred)</option>
                                <option value="transferred" {{ $flagPicked($params['salary_status'], 'transferred') ? 'selected' : '' }}>Transferred</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3 col-xl-2" data-filter="salary_state">
                            <label class="form-label small" for="reportSalaryState">Salary in master</label>
                            <select class="form-select js-report-select" id="reportSalaryState" name="salary_state[]" multiple data-placeholder="All">
                                <option value="set" {{ $flagPicked($params['salary_state'], 'set') ? 'selected' : '' }}>Salary set</option>
                                <option value="missing" {{ $flagPicked($params['salary_state'], 'missing') ? 'selected' : '' }}>Salary not set</option>
                            </select>
                        </div>
                        @foreach(['pf' => 'PF', 'esic' => 'ESIC', 'tds' => 'TDS'] as $flag => $flagLabel)
                            <div class="col-4 col-md-2 col-xl-1" data-filter="{{ $flag }}">
                                <label class="form-label small" for="report{{ $flag }}">{{ $flagLabel }}</label>
                                <select class="form-select js-report-select" id="report{{ $flag }}" name="{{ $flag }}[]" multiple data-placeholder="Any">
                                    <option value="yes" {{ $flagPicked($params[$flag], 'yes') ? 'selected' : '' }}>Yes</option>
                                    <option value="no" {{ $flagPicked($params[$flag], 'no') ? 'selected' : '' }}>No</option>
                                </select>
                            </div>
                        @endforeach
                        <div class="col-6 col-md-3 col-xl-2" data-filter="leave_status">
                            <label class="form-label small" for="reportLeaveStatus">Leave status</label>
                            <select class="form-select js-report-select" id="reportLeaveStatus" name="leave_status[]" multiple data-placeholder="All">
                                @foreach(\App\Support\PayrollConstants::leaveStatusOptions() as $value => $label)
                                    <option value="{{ $value }}" {{ in_array((int) $value, $params['leave_status'], true) ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-xl-3" data-filter="leave_type">
                            <label class="form-label small" for="reportLeaveTypes">Leave type</label>
                            <select class="form-select js-report-select" id="reportLeaveTypes" name="leave_types[]" multiple data-placeholder="All leave types">
                                @foreach($leaveTypes as $id => $name)
                                    <option value="{{ $id }}" {{ in_array($id, $params['leave_types'], true) ? 'selected' : '' }}>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="report-step">
                <div class="report-step-number">3</div>
                <div class="report-step-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <label class="form-label fw-medium mb-0">Which columns?</label>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Column shortcuts">
                            <button type="button" class="btn btn-label-secondary" data-columns-preset="default">Usual</button>
                            <button type="button" class="btn btn-label-secondary" data-columns-preset="all">All</button>
                            <button type="button" class="btn btn-label-secondary" data-columns-preset="none">None</button>
                        </div>
                    </div>
                    <div class="alert alert-info small py-2 mb-2 d-none" data-paysheet-only-note><i class="ti ti-info-circle me-1"></i>Shown as a Paysheet: it has the Paysheet's own columns (pick them with Columns on the sheet). These columns are for the Table.</div>
                    <div class="report-columns" data-report-columns></div>

                    <div class="report-formulas-box mt-3">
                        <strong class="small d-block mb-2">Your own columns, with a formula (as in Excel)</strong>
                        <div data-report-formulas></div>
                        <button type="button" class="btn btn-sm btn-label-primary" data-add-formula>
                            <i class="ti ti-math-function me-1"></i> Add formula column
                        </button>
                        <div class="form-text">
                            Write column names in [ ] and use + − × ÷ ( ) and %. "Insert column" puts a name in for you.
                            Examples: <em>[Net Pay] - [Loan]</em>, <em>[Basic] * 12%</em>, <em>[PF Employee] / [Gross] * 100</em>.
                            Amount and Number columns are added up in the total; a Percent column's total is worked out from the totals.
                        </div>
                    </div>

                    <input type="hidden" name="column_order" value="{{ $params['column_order'] ? 1 : 0 }}" data-column-order-flag>
                    <div class="report-order-box mt-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <strong class="small">Order of the columns: on screen, Print, PDF and Excel</strong>
                            <button type="button" class="btn btn-sm btn-link px-0" data-column-order-reset title="Put the columns back in the report's usual order">
                                <i class="ti ti-arrow-back-up me-1"></i> Usual order
                            </button>
                        </div>
                        <div class="report-order-list" data-report-order></div>
                        <div class="form-text">Drag a column to its place, or move it with ‹ ›.</div>
                    </div>
                </div>
            </div>

            <div class="report-step">
                <div class="report-step-number">4</div>
                <div class="report-step-body">
                    <button type="button" class="btn btn-link px-0 fw-medium report-more-toggle" data-bs-toggle="collapse" data-bs-target="#reportMoreOptions" aria-expanded="{{ $params['conditions'] || $params['group_by'] || $params['search'] !== '' ? 'true' : 'false' }}">
                        <i class="ti ti-adjustments-horizontal me-1"></i> More options: conditions, totals by group, sorting, search
                        <i class="ti ti-chevron-down ms-1"></i>
                    </button>
                    <div class="collapse {{ $params['conditions'] || $params['group_by'] || $params['search'] !== '' ? 'show' : '' }}" id="reportMoreOptions">
                        <div class="row g-3 mt-1">
                            <div class="col-12">
                                <div class="report-conditions-box">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                        <strong class="small">Show only rows where</strong>
                                        <select class="form-select form-select-sm w-auto" name="match" aria-label="Match conditions">
                                            <option value="all" {{ $params['match'] === 'all' ? 'selected' : '' }}>all conditions match</option>
                                            <option value="any" {{ $params['match'] === 'any' ? 'selected' : '' }}>any condition matches</option>
                                        </select>
                                    </div>
                                    <div data-report-conditions></div>
                                    <button type="button" class="btn btn-sm btn-label-primary mt-1" data-add-condition>
                                        <i class="ti ti-plus me-1"></i> Add condition
                                    </button>
                                    <div class="form-text">Example: <em>Net Pay</em> more than <em>50000</em>, or <em>LOP Days</em> more than <em>0</em>.</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small" for="reportGroupBy">Total by</label>
                                <select class="form-select" id="reportGroupBy" name="group_by" data-report-group></select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small" for="reportMode">Show</label>
                                <select class="form-select" id="reportMode" name="mode">
                                    <option value="detail" {{ $params['mode'] === 'detail' ? 'selected' : '' }}>Every row, with group totals</option>
                                    <option value="summary" {{ $params['mode'] === 'summary' ? 'selected' : '' }}>Only one total line per group</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small" for="reportSearch">Search in report</label>
                                <input type="search" class="form-control" id="reportSearch" name="search" value="{{ $params['search'] }}" placeholder="Name, code, department…">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small" for="reportTitle">Report title (optional)</label>
                                <input type="text" class="form-control" id="reportTitle" name="title" maxlength="120" value="{{ $params['title'] }}" placeholder="Printed on top of the PDF">
                            </div>
                            <div class="col-12">
                                <input type="hidden" name="merge_employee" value="0">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="reportMergeEmployee" name="merge_employee" value="1" {{ $params['merge_employee'] ? 'checked' : '' }} data-report-merge>
                                    <label class="form-check-label" for="reportMergeEmployee">Show each employee once: when an employee has several rows (e.g. months), keep them together with the name, code and department written only once</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small" for="reportPerPage">Rows per page on screen</label>
                                <select class="form-select" id="reportPerPage" name="per_page">
                                    @foreach($perPageOptions as $size)
                                        <option value="{{ $size }}" {{ $params['per_page'] === $size ? 'selected' : '' }}>{{ $size }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="report-actions">
                <button type="button" class="btn btn-primary" data-report-run>
                    <i class="ti ti-table me-1"></i> Show report
                </button>
                <button type="button" class="btn btn-label-secondary" data-report-reset title="Clear all filters, conditions and grouping for this report">
                    <i class="ti ti-filter-off me-1"></i> Reset filters <span class="badge bg-danger ms-1 d-none" data-filter-count></span>
                </button>
                <div class="dropup">
                    <button type="button" class="btn btn-label-success dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" data-report-download>
                        <i class="ti ti-download me-1"></i> Download
                    </button>
                    <div class="dropdown-menu">
                        <button type="button" class="dropdown-item" data-report-export="xlsx" title="Excel file with the company name and report title on top">
                            <i class="ti ti-file-spreadsheet me-2"></i>Excel
                        </button>
                        <button type="button" class="dropdown-item" data-report-export="csv" title="Plain data, no heading">
                            <i class="ti ti-file-text me-2"></i>CSV
                        </button>
                        <button type="button" class="dropdown-item" data-report-export="pdf">
                            <i class="ti ti-pdf me-2"></i>PDF
                        </button>
                    </div>
                </div>
                <button type="button" class="btn btn-label-primary" data-report-print title="Opens the whole report as a PDF, ready to print">
                    <i class="ti ti-printer me-1"></i> Print
                </button>
                {{-- Page for Print, PDF and Excel (remembered in this browser). Auto: sideways when there are many columns. --}}
                <div class="dropup" data-report-page-box>
                    <button type="button" class="btn btn-label-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Page size for Print, PDF and Excel">
                        <i class="ti ti-file me-1"></i> <span data-report-page-label>A4 · Auto</span>
                    </button>
                    <div class="dropdown-menu p-3" style="min-width: 15rem;">
                        <div class="small text-muted mb-2">Page for Print, PDF and Excel</div>
                        <label class="form-label small mb-1">Size</label>
                        <select class="form-select form-select-sm mb-2" data-report-paper aria-label="Page size">
                            @foreach(config('payroll.payslip_print.papers') as $paperKey => $paper)
                                <option value="{{ $paperKey }}" @if($paperKey === 'a4') selected @endif>{{ $paper['label'] }}</option>
                            @endforeach
                        </select>
                        <label class="form-label small mb-1">Orientation</label>
                        <select class="form-select form-select-sm" data-report-orientation aria-label="Orientation">
                            <option value="auto" selected>Auto</option>
                            <option value="landscape">Landscape</option>
                            <option value="portrait">Portrait</option>
                        </select>
                    </div>
                </div>
                <button type="button" class="btn btn-label-secondary" data-report-save>
                    <i class="ti ti-device-floppy me-1"></i> Save this report
                </button>
                <button type="button" class="btn btn-label-secondary" data-report-copy-link title="Copy a link that opens this exact report as a PDF">
                    <i class="ti ti-link me-1"></i> Copy link
                </button>
            </div>
        </div>
    </form>

    <template id="reportConditionTemplate">
        <div class="report-condition-row">
            <select class="form-select form-select-sm" data-condition-column aria-label="Column"></select>
            <select class="form-select form-select-sm" data-condition-op aria-label="Operator">
                @foreach($operators as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <input type="text" class="form-control form-control-sm" data-condition-value aria-label="Value" placeholder="value">
            <button type="button" class="btn btn-sm btn-icon btn-label-danger" data-remove-condition title="Remove condition"><i class="ti ti-x"></i></button>
        </div>
    </template>

    <template id="reportFormulaTemplate">
        <div class="report-formula-row">
            <input type="hidden" data-formula-key>
            <input type="text" class="form-control form-control-sm" data-formula-label maxlength="60" aria-label="Column name" placeholder="Column name, e.g. Take Home">
            <div class="input-group input-group-sm">
                <span class="input-group-text">=</span>
                <input type="text" class="form-control" data-formula-expr maxlength="300" aria-label="Formula" placeholder="[Net Pay] - [Loan]" spellcheck="false" autocomplete="off">
            </div>
            <select class="form-select form-select-sm" data-formula-insert aria-label="Insert column"></select>
            <select class="form-select form-select-sm" data-formula-type aria-label="Show as">
                <option value="money">Amount</option>
                <option value="number">Number</option>
                <option value="percent">Percent (%)</option>
            </select>
            <button type="button" class="btn btn-sm btn-icon btn-label-danger" data-remove-formula title="Remove this column"><i class="ti ti-x"></i></button>
        </div>
    </template>

    <div id="reportResult" class="report-result" aria-live="polite">
        @if($paysheet ?? null)
            {!! $paysheet !!}
        @elseif($result)
            @include('payroll.reports-result', ['result' => $result])
        @else
            <div class="card">
                <div class="card-body text-center text-muted py-5">
                    <i class="ti ti-report-analytics report-empty-icon"></i>
                    <p class="mb-0 mt-2">Choose a ready report above, or set the options and press <strong>Show report</strong>.</p>
                </div>
            </div>
        @endif
    </div>

    @component('shared.modal-shell', ['modalId' => 'reportSaveModal', 'dialogClass' => 'modal-md modal-simple modal-dialog-centered'])
        <div class="text-center mb-4">
            <h3 class="mb-2">Save this report</h3>
            <p class="text-muted mb-0">It will appear under "Saved reports". Months like "last month" are saved as chosen dates.</p>
        </div>
        <form data-report-save-form>
            <div class="mb-3">
                <label class="form-label" for="reportTemplateName">Report name</label>
                <input type="text" class="form-control" id="reportTemplateName" name="template_name" maxlength="120" required placeholder="e.g. Jhansi unit — monthly PF">
            </div>
            <label class="form-check mb-4">
                <input type="checkbox" class="form-check-input" name="shared" value="1" checked>
                <span class="form-check-label">Everyone who can see reports can use it</span>
            </label>
            <div class="text-center">
                <button type="submit" class="btn btn-primary me-sm-3 me-1">Save</button>
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
            </div>
        </form>
    @endcomponent
</div>
