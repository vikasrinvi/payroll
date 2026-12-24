{{--
    Payroll run (eye button in Payroll Runs), shown in the common view modal: the employee paysheet
    in the old system's layout — each column holds several headings one under the other
    (e.g. Pres / EL / CL / ML / Abs) with the values in the same order. Paysheet columns show by
    default; add-ons can be ticked in Columns (remembered in this browser). Print prints this table;
    Download gives the same columns as PDF or CSV.
--}}
@php
    $money = function ($value) {
        return \App\Support\Money::format($value);
    };
    $monthLabel = \Carbon\Carbon::createFromFormat('Y-m', $run->period->period_key)->format('F Y');
    $printedOn = now()->timezone(config('payroll.display_timezone'));
    // Columns (same for print, PDF and CSV): App\Support\PaysheetColumns.
    $groups = \App\Support\PaysheetColumns::groups($sheet, $totals, $leaveCodes);
    $visible = count(array_filter($groups, function ($group) { return $group[1]; }));
    $menuLabel = function (array $headings) {
        return implode(' / ', $headings);
    };
@endphp
<div data-col-table="payroll-run-paysheet-v3" data-print-title="Paysheet {{ $monthLabel }}{{ $codeFrom !== '' || $codeTo !== '' ? ' ' . $codeFrom . '-' . $codeTo : '' }}{{ $category !== '' ? ' ' . $categories[$category] : '' }}" data-download-url="{{ route('payroll.runs.download', ['payrollRun' => $run, 'details' => $details ? 1 : null, 'from' => $codeFrom ?: null, 'to' => $codeTo ?: null, 'category' => $category] + \App\Support\PaysheetFilters::used($filters)) }}"
    data-paysheet-url="{{ route('payroll.runs.show', $run) }}">
    {{-- Summary of the run (follows the Emp. Code range). --}}
    <div class="paysheet-summary mb-3">
        <div class="paysheet-summary-item">
            <div class="paysheet-summary-label">Month</div>
            <div class="paysheet-summary-value">{{ $monthLabel }}</div>
            <div class="paysheet-summary-note">Run #{{ $run->id }} · Revision {{ $run->revision }}</div>
        </div>
        <div class="paysheet-summary-item">
            <div class="paysheet-summary-label">Employees</div>
            <div class="paysheet-summary-value">{{ $sheet->count() }}</div>
            <div class="paysheet-summary-note">{{ $transferred }} transferred · {{ $sheet->count() - $transferred }} draft</div>
        </div>
        <div class="paysheet-summary-item">
            <div class="paysheet-summary-label">Gross</div>
            <div class="paysheet-summary-value">{{ $money($totals['gross']) }}</div>
            <div class="paysheet-summary-note">Deductions − {{ $money($totals['deductions']) }}</div>
        </div>
        <div class="paysheet-summary-item is-net">
            <div class="paysheet-summary-label">Net payable</div>
            <div class="paysheet-summary-value">{{ $money($totals['net']) }}</div>
            <div class="paysheet-summary-note"><span class="badge bg-label-{{ $run->status === \App\Support\PayrollConstants::PAYROLL_PAID ? 'success' : 'warning' }}">{{ \App\Support\PayrollConstants::payrollStatusLabel($run->status) }}</span></div>
        </div>
    </div>

    {{-- Toolbar: what is shown on the left, what to do with it on the right. --}}
    <div class="paysheet-toolbar mb-2">
        {{-- Any word of the employee's details or amounts; the table, totals, Print and Download follow it. --}}
        <div class="input-group input-group-sm flex-nowrap" style="width: auto;">
            <span class="input-group-text"><i class="ti ti-search"></i></span>
            <input type="search" class="form-control" style="width: 15rem;" value="{{ $filters['f_search'] }}" maxlength="120" placeholder="Search name, code, UAN, bank, amount…" autocomplete="off" aria-label="Search the paysheet" data-paysheet-search>
        </div>
        {{-- Only employees from one code to another (either may be empty); the table, totals, Print and Download follow it. --}}
        <form id="paysheetRange{{ $run->id }}" class="input-group input-group-sm flex-nowrap" style="width: auto;" data-paysheet-range title="Only employees whose code is in this range. Leave From or To empty for the first / last employee.">
            <span class="input-group-text">Emp. Code</span>
            <input type="text" class="form-control" style="width: 6rem;" name="from" value="{{ $codeFrom }}" placeholder="From" autocomplete="off">
            <input type="text" class="form-control" style="width: 6rem;" name="to" value="{{ $codeTo }}" placeholder="To" autocomplete="off">
            <button type="submit" class="btn btn-primary" title="Show this range"><i class="ti ti-filter"></i></button>
            @if($codeFrom !== '' || $codeTo !== '' || $category !== '')
                <button type="button" class="btn btn-label-secondary" data-paysheet-range-clear title="All employees"><i class="ti ti-x"></i></button>
            @endif
        </form>
        {{-- Only one employee category (with the code range too); the sheet reloads as soon as it is picked. --}}
        <select class="form-select form-select-sm" style="width: auto; height: 2.125rem;" name="category" form="paysheetRange{{ $run->id }}" data-paysheet-category aria-label="Employee Category">
            <option value="">All categories</option>
            @foreach($categories as $categoryKey => $categoryLabel)
                <option value="{{ $categoryKey }}" @if((string) $categoryKey === $category) selected @endif>{{ $categoryLabel }}</option>
            @endforeach
        </select>
        {{-- Every other filter (bank, PF, ESIC, department, dates…) in its own window; the number says how many are in use. --}}
        <button type="button" class="btn btn-sm {{ $filtersUsed ? 'btn-primary' : 'btn-outline-primary' }}" style="height: 2.125rem;" data-paysheet-filters-open aria-haspopup="dialog">
            <i class="ti ti-adjustments-horizontal me-1"></i> Filters @if($filtersUsed)<span class="badge bg-white text-primary ms-1">{{ $filtersUsed }}</span>@endif
        </button>
        <button type="button" class="btn btn-sm btn-label-secondary" style="height: 2.125rem;" data-paysheet-reset title="Back to how the sheet opens: no code range, the default category, no filters"><i class="ti ti-refresh me-1"></i> Reset</button>
        {{-- On: every head and deduction in its own column; the table, Print and Download follow it at once. --}}
        <label class="form-check form-switch mb-0" title="On: every salary head and deduction in its own column. Off: Basic, DA, Other and Other Deductions, as on the payslip.">
            <input type="checkbox" class="form-check-input" role="switch" data-paysheet-details @if($details) checked @endif>
            <span class="form-check-label">Paysheet details</span>
        </label>

        @include('payroll.partials.paysheet-actions')
    </div>

    {{-- Filters window (a <dialog>, so it opens on top of the paysheet's own window): choices come from this
         run's employees (e.g. only the banks they have). Apply reloads the sheet; the table, totals, Print and
         Download follow it. --}}
    @php
        $selectBox = function (string $name, string $label, array $choices) use ($filters) {
            $html = '<label class="form-label small mb-1">' . e($label) . '</label><select class="form-select form-select-sm" name="' . e($name) . '"><option value="">All</option>';
            foreach ($choices as $value => $text) {
                $html .= '<option value="' . e($value) . '"' . ((string) $value === $filters[$name] ? ' selected' : '') . '>' . e($text) . '</option>';
            }

            return new \Illuminate\Support\HtmlString($html . '</select>');
        };
    @endphp
    <dialog class="paysheet-filter-dialog" data-paysheet-filter-dialog aria-labelledby="paysheetFiltersTitle{{ $run->id }}">
    <form class="paysheet-filters modal-content" data-paysheet-filters>
        <div class="modal-header">
            <h5 class="modal-title" id="paysheetFiltersTitle{{ $run->id }}"><i class="ti ti-adjustments-horizontal me-1"></i> Paysheet Filters <span class="text-muted fw-normal small">· {{ $monthLabel }}</span></h5>
            <button type="button" class="btn-close" data-paysheet-filters-close aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-12"><div class="small text-muted text-uppercase fw-medium">Payment</div></div>
                <div class="col-6 col-md-4">{{ $selectBox('f_bank', 'Bank', $filterOptions['f_bank']) }}</div>
                <div class="col-6 col-md-4">{{ $selectBox('f_pay', 'Payment Mode', $filterOptions['f_pay']) }}</div>
                <div class="col-6 col-md-4">{{ $selectBox('f_state', 'Salary Status', ['draft' => 'Draft', 'transferred' => 'Transferred']) }}</div>
                <div class="col-12 pt-1"><div class="small text-muted text-uppercase fw-medium">Statutory</div></div>
                <div class="col-6 col-md-4">{{ $selectBox('f_pf', 'PF', ['yes' => 'PF deducted', 'no' => 'No PF']) }}</div>
                <div class="col-6 col-md-4">{{ $selectBox('f_esic', 'ESIC', ['yes' => 'ESIC deducted', 'no' => 'No ESIC']) }}</div>
                <div class="col-12 pt-1"><div class="small text-muted text-uppercase fw-medium">Employee</div></div>
                <div class="col-6 col-md-4">{{ $selectBox('f_dept', 'Department', $filterOptions['f_dept']) }}</div>
                <div class="col-6 col-md-4">{{ $selectBox('f_desig', 'Designation', $filterOptions['f_desig']) }}</div>
                <div class="col-6 col-md-4">{{ $selectBox('f_grade', 'Grade', $filterOptions['f_grade']) }}</div>
                <div class="col-12 pt-1"><div class="small text-muted text-uppercase fw-medium">Range</div></div>
                <div class="col-12 col-md-6">
                    <label class="form-label small mb-1">Joining Date</label>
                    <div class="input-group input-group-sm">
                        <input type="date" class="form-control" name="f_joined_from" value="{{ $filters['f_joined_from'] }}" aria-label="Joined from">
                        <span class="input-group-text">to</span>
                        <input type="date" class="form-control" name="f_joined_to" value="{{ $filters['f_joined_to'] }}" aria-label="Joined to">
                    </div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small mb-1">Net Payable (₹)</label>
                    <div class="input-group input-group-sm">
                        <input type="number" class="form-control" name="f_net_min" value="{{ $filters['f_net_min'] }}" min="0" step="1" placeholder="From" aria-label="Net payable from">
                        <span class="input-group-text">to</span>
                        <input type="number" class="form-control" name="f_net_max" value="{{ $filters['f_net_max'] }}" min="0" step="1" placeholder="To" aria-label="Net payable to">
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-label-secondary me-auto" data-paysheet-filters-clear><i class="ti ti-filter-off me-1"></i> Clear filters</button>
            <button type="button" class="btn btn-label-secondary" data-paysheet-filters-close>Cancel</button>
            <button type="submit" class="btn btn-primary"><i class="ti ti-filter me-1"></i> Apply</button>
        </div>
    </form>
    </dialog>

    @include('payroll.partials.paysheet-table', ['sheetHeading' => 'EMPLOYEE PAYSHEET FOR THE MONTH ' . strtoupper($monthLabel), 'emptyText' => 'No salary in this run.'])
</div>
