@php
    $money = function ($amount) {
        return \App\Support\Money::format((float) $amount);
    };
    $canManage = $can('quick_adjust.manage');
    $amount = function ($value) {
        return (float) $value > 0 ? rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') : '';
    };
@endphp
<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><a href="{{ route('payroll.index', ['month' => $selectedMonth]) }}" data-ajax-link class="text-muted fw-light">Salary Register</a> <span class="text-muted fw-light">/</span> Quick Arrears &amp; Deductions @include('shared.page-help', ['key' => 'quick_adjust'])</h4>
        <p class="text-muted mb-0">Every salary of the month in one sheet. Type the <strong>Arrears / Incentive</strong> to add and the <strong>Extra Deduction</strong> to cut for this month only (with a note if you like), then press <strong>Save</strong>. It is the same as <i class="ti ti-pencil"></i> Adjust on one salary; a transferred salary cannot be changed.</p>
    </div>
    <form method="GET" action="{{ route('payroll.quick-adjust') }}" class="d-flex gap-2 align-items-center">
        <input type="month" name="month" value="{{ $selectedMonth }}" max="{{ now()->format('Y-m') }}" class="form-control" aria-label="Salary month">
        <button type="submit" class="btn btn-primary"><i class="ti ti-calendar-search me-1"></i> View</button>
    </form>
</div>

<div class="card" data-quick-adjust>
    <div class="card-header">
        <div class="d-flex flex-wrap gap-2 align-items-end filter-bar">
            <div>
                <label class="form-label small mb-1" for="quickAdjustSearch">Search</label>
                <input type="search" id="quickAdjustSearch" class="form-control form-control-sm" placeholder="Name or code" data-qa2-search autocomplete="off">
            </div>
            <div>
                <label class="form-label small mb-1" for="quickAdjustFrom">Emp. Code</label>
                <div class="input-group input-group-sm flex-nowrap" title="Only employees whose code is in this range. Leave From or To empty for the first / last employee.">
                    <input type="text" id="quickAdjustFrom" class="form-control" style="width: 6rem;" placeholder="From" data-qa2-code-from autocomplete="off" aria-label="Emp. Code from">
                    <input type="text" class="form-control" style="width: 6rem;" placeholder="To" data-qa2-code-to autocomplete="off" aria-label="Emp. Code to">
                </div>
            </div>
            <div class="quick-employee-category">
                <label class="form-label small mb-1" for="quickAdjustCategory">Employee Category</label>
                <select id="quickAdjustCategory" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All categories" data-qa2-category>
                    {{-- Opens with the default category (Office Staff) picked; Clear shows everyone. --}}
                    @php $defaultCategory = $categoryFilterDefault; @endphp
                    @foreach($categories as $categoryKey => $categoryLabel)
                        <option value="{{ $categoryKey }}" @if((string) $categoryKey === $defaultCategory) selected @endif>{{ $categoryLabel }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" class="btn btn-sm btn-label-secondary" data-qa2-clear disabled title="Clear search and filters"><i class="ti ti-filter-off me-1"></i> Clear</button>
            <div class="ms-md-auto d-flex flex-wrap gap-2 align-items-center">
                <div class="small text-muted" data-qa2-changed>No changes yet</div>
                @if($canManage)
                    <button type="submit" form="quickAdjustForm" class="btn btn-sm btn-primary" data-qa2-save disabled>
                        <i class="ti ti-device-floppy me-1"></i> Save
                    </button>
                @endif
            </div>
        </div>
    </div>

    <form id="quickAdjustForm" method="POST" action="{{ route('payroll.quick-adjust.save') }}" data-ajax-form data-quick-adjust-form data-no-validate>
        @csrf
        <input type="hidden" name="month" value="{{ $selectedMonth }}">
        <input type="hidden" name="rows_json" value="" data-qa2-json>
        <div class="table-responsive quick-salary-wrap table-fixed-height">
            <table data-sortable class="table table-sm table-bordered align-middle mb-0 quick-salary-table quick-adjust-table">
                <thead>
                    <tr>
                        <th class="quick-salary-employee">Employee</th>
                        <th class="text-end text-nowrap" title="Earned this month (before the arrears below)">Gross<div class="small text-muted fw-normal">earned</div></th>
                        <th class="text-center text-nowrap">Arrears / Incentive<div class="small text-muted fw-normal">add</div></th>
                        <th class="text-center text-nowrap">Note</th>
                        <th class="text-center text-nowrap quick-salary-deduct">Extra Deduction<div class="small text-muted fw-normal">cut, whole rupees</div></th>
                        <th class="text-center text-nowrap quick-salary-deduct">Note</th>
                        <th class="text-end text-nowrap quick-salary-net" title="Net pay with the amounts in this row (worked out exactly on Save)">Net Pay</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $employee = $row['employee'];
                            $salary = $row['salary'];
                            $values = $row['values'];
                            $locked = $row['transferred'] || ! $canManage;
                            $earnedGross = (float) $salary->gross_pay - (float) $values['extra_earning'];
                        @endphp
                        <tr data-qa2-row="{{ $salary->id }}" data-code="{{ optional($employee)->employee_code }}" data-exact="{{ (float) $salary->net_pay - (float) $salary->round_off }}"
                            data-search="{{ strtolower(optional($employee)->employee_code . ' ' . optional($employee)->name . ' ' . optional($employee)->designation) }}"
                            data-category="{{ $employee ? $employee->filter_category_key : 'none' }}" class="{{ $row['transferred'] ? 'table-light' : '' }}">
                            <td class="quick-salary-employee text-nowrap" title="{{ optional($employee)->name }} · {{ optional($employee)->employee_code }}">
                                <span class="text-muted me-1" data-serial data-serial-dot></span><span class="fw-medium">{{ optional($employee)->name }}</span>
                                <span class="small text-muted ms-1">{{ optional($employee)->employee_code }}</span>
                                @if($row['transferred'])<span class="badge bg-label-secondary ms-1" title="{{ __('messages.payroll.locked', ['name' => optional($employee)->name]) }}"><i class="ti ti-lock me-1"></i>Transferred</span>@endif
                            </td>
                            <td class="text-end text-nowrap">{{ $money($earnedGross) }}</td>
                            <td><input type="number" min="0" step="0.01" class="form-control form-control-sm quick-salary-input text-end" value="{{ $amount($values['extra_earning']) }}" placeholder="0" data-qa2-field="extra_earning" data-original="{{ $amount($values['extra_earning']) }}" aria-label="Arrears / Incentive of {{ optional($employee)->name }}" @if($locked) disabled @endif></td>
                            <td><input type="text" maxlength="150" class="form-control form-control-sm quick-adjust-note" value="{{ $values['extra_earning_note'] }}" placeholder="e.g. Arrears Apr–Jun" data-qa2-field="extra_earning_note" data-original="{{ $values['extra_earning_note'] }}" aria-label="Arrears note of {{ optional($employee)->name }}" @if($locked) disabled @endif></td>
                            <td class="quick-salary-deduct"><input type="number" min="0" step="1" class="form-control form-control-sm quick-salary-input text-end" value="{{ $amount($values['extra_deduction']) }}" placeholder="0" data-qa2-field="extra_deduction" data-original="{{ $amount($values['extra_deduction']) }}" aria-label="Extra deduction of {{ optional($employee)->name }}" @if($locked) disabled @endif></td>
                            <td class="quick-salary-deduct"><input type="text" maxlength="150" class="form-control form-control-sm quick-adjust-note" value="{{ $values['extra_deduction_note'] }}" placeholder="e.g. Canteen" data-qa2-field="extra_deduction_note" data-original="{{ $values['extra_deduction_note'] }}" aria-label="Deduction note of {{ optional($employee)->name }}" @if($locked) disabled @endif></td>
                            <td class="text-end fw-bold text-nowrap quick-salary-net" data-qa2-net>{{ $money($salary->net_pay) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-5">No salary for {{ $monthLabel }} yet. Generate it in the <a href="{{ route('payroll.index', ['month' => $selectedMonth]) }}" data-ajax-link>Salary Register</a> first.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
    <div class="card-footer small text-muted" data-qa2-count></div>
</div>
