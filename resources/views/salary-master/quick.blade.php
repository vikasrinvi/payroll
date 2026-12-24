@php
    $money = function ($amount) {
        return \App\Support\Money::format((float) $amount);
    };
    $canManage = $can('quick_salary.manage');
    // Heads grouped for the column chooser (popup on open and the Columns button).
    $headGroups = ['Add' => $heads->filter->isAdd(), 'Deduct' => $heads->reject->isAdd()];
@endphp
<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Employees /</span> Quick Salary @include('shared.page-help', ['key' => 'quick_salary'])</h4>
        <p class="text-muted mb-0">Every working employee with today's salary, one column per head. Change the amounts that change and press <strong>Save</strong>. Each row's <strong>Effective From</strong> (or the date above, for all rows) applies <strong>only to the boxes you changed</strong> in that row: e.g. change only DA and Basic keeps its own date and history. Each changed head gets a new entry from that date and its old one ends the day before (as in <a href="{{ route('salary-master.index') }}" data-ajax-link>Salary Master</a>). Empty a head to stop it. A head shown with <strong>%</strong> is a % of Basic.</p>
    </div>
</div>

<div class="card" data-quick-salary>
    <div class="card-header">
        <div class="d-flex flex-wrap gap-2 align-items-end filter-bar">
            <div>
                <label class="form-label small mb-1" for="quickSalarySearch">Search</label>
                <input type="search" id="quickSalarySearch" class="form-control form-control-sm" placeholder="Name or code" data-qs-search autocomplete="off">
            </div>
            <div style="min-width: 12rem">
                <label class="form-label small mb-1" for="quickSalaryCategory">Employee Category</label>
                <select id="quickSalaryCategory" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All categories" data-qs-category>
                    {{-- Opens with the default category (Office Staff) picked; Clear shows everyone. --}}
                    @php $defaultCategory = $categoryFilterDefault; @endphp
                    @foreach($categories as $categoryKey => $categoryLabel)
                        <option value="{{ $categoryKey }}" @if((string) $categoryKey === $defaultCategory) selected @endif>{{ $categoryLabel }}</option>
                    @endforeach
                </select>
            </div>
            <button type="button" class="btn btn-sm btn-label-secondary" data-qs-clear disabled title="Clear search and filters"><i class="ti ti-filter-off me-1"></i> Clear</button>
            {{-- Which head columns are shown; the same choice as the popup on opening the page. --}}
            <div class="dropdown">
                <button type="button" class="btn btn-sm btn-label-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Columns to change">
                    <i class="ti ti-columns me-1"></i> Columns: <span data-qs-col-count>All</span>
                </button>
                <div class="dropdown-menu p-3 quick-salary-columns-menu">
                    <div class="d-flex gap-2 mb-2">
                        <button type="button" class="btn btn-xs btn-label-primary" data-qs-col-all>Select all</button>
                        <button type="button" class="btn btn-xs btn-label-secondary" data-qs-col-none>Clear</button>
                    </div>
                    @foreach($headGroups as $group => $groupHeads)
                        @if($groupHeads->isNotEmpty())
                            <div class="small fw-semibold text-uppercase text-muted mt-2 mb-1">{{ $group }}</div>
                            @foreach($groupHeads as $head)
                                <label class="form-check mb-1">
                                    <input type="checkbox" class="form-check-input" value="{{ $head->id }}" data-qs-col-check checked>
                                    <span class="form-check-label">{{ $head->name }}</span>
                                </label>
                            @endforeach
                        @endif
                    @endforeach
                </div>
            </div>
            <div class="ms-md-auto d-flex flex-wrap gap-2 align-items-end">
                <div>
                    <label class="form-label small mb-1" for="quickSalaryFrom" title="Used for every changed row that has no date of its own">Effective From <span class="text-muted">(all rows)</span></label>
                    <input type="date" id="quickSalaryFrom" name="effective_from" form="quickSalaryForm" class="form-control form-control-sm"
                        min="2000-01-01" max="{{ now()->addYears(2)->toDateString() }}" data-qs-all-from>
                </div>
                <div class="small text-muted align-self-center" data-qs-changed>No changes yet</div>
                @if($canManage)
                    <button type="submit" form="quickSalaryForm" class="btn btn-sm btn-primary" data-qs-save disabled>
                        <i class="ti ti-device-floppy me-1"></i> Save
                    </button>
                @endif
            </div>
        </div>
    </div>

    {{-- No inline messages under the boxes (rows keep one height); the save names any wrong row. --}}
    <form id="quickSalaryForm" method="POST" action="{{ route('salary-master.quick.save') }}" data-ajax-form data-quick-salary-form data-no-validate>
        @csrf
        <input type="hidden" name="rows_json" value="" data-qs-json>
        <div class="table-responsive quick-salary-wrap table-fixed-height">
            <table data-sortable class="table table-sm table-bordered align-middle mb-0 quick-salary-table">
                <thead>
                    <tr>
                        <th class="quick-salary-employee">Employee</th>
                        <th class="text-end">Gross</th>
                        <th class="text-center text-nowrap" title="Used only for the boxes changed in this row; empty = Effective From above">Effective From<div class="small text-muted fw-normal">changed boxes</div></th>
                        @foreach($heads as $head)
                            <th class="text-center text-nowrap {{ $head->isAdd() ? '' : 'quick-salary-deduct' }}" data-qs-col="{{ $head->id }}" title="{{ $head->name }}{{ $head->isAdd() ? '' : ' (deduct)' }}">
                                {{ $head->name }}@if($head->code === $basicHeadCode) <span class="text-danger">*</span>@endif
                                <div class="small text-muted fw-normal">{{ $head->isAdd() ? 'add' : 'deduct' }}</div>
                            </th>
                        @endforeach
                        {{-- Worked out from the row, never typed: full-month estimate. --}}
                        <th class="text-end text-nowrap quick-salary-cut" title="Employee PF of this salary for a full month, by the employee's PF type (set on the employee)">Employee PF<div class="small text-muted fw-normal">full month</div></th>
                        <th class="text-end text-nowrap quick-salary-cut" title="Employee ESIC of this salary for a full month, by today's ESIC rule (set on the employee)">ESIC<div class="small text-muted fw-normal">full month</div></th>
                        <th class="text-end text-nowrap quick-salary-cut" title="Deduct heads (loan, other expense, fixed TDS…) + PF + ESIC">Total Deduct<div class="small text-muted fw-normal">full month</div></th>
                        <th class="text-end text-nowrap quick-salary-net" title="Gross − Total Deduct: in hand, paid to the bank account for a full month (days not worked are cut when salary is made)">Net to Account<div class="small text-muted fw-normal">in hand</div></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $employee = $row['employee'];
                        @endphp
                        <tr data-qs-row="{{ $employee->id }}" data-pf='@json($row['pf'])' data-esic='@json($row['esic'])'
                            data-search="{{ strtolower($employee->employee_code . ' ' . $employee->name . ' ' . $employee->designation) }}"
                            data-category="{{ $employee->filter_category_key }}">
                            <td class="quick-salary-employee text-nowrap" title="{{ $employee->name }} · {{ $employee->employee_code }} · {{ optional($employee->department)->name ?: '-' }}">
                                <span class="text-muted me-1" data-serial data-serial-dot></span><span class="fw-medium">{{ $employee->name }}</span>
                                <span class="small text-muted ms-1">{{ $employee->employee_code }} · {{ optional($employee->department)->name ?: '-' }}</span>
                            </td>
                            <td class="text-end fw-semibold text-nowrap" data-qs-gross>{{ $money($row['gross']) }}</td>
                            <td>
                                <input type="date" class="form-control form-control-sm quick-salary-date" data-qs-from
                                    min="{{ optional($employee->joining_date)->toDateString() ?: '2000-01-01' }}" max="{{ now()->addYears(2)->toDateString() }}"
                                    aria-label="Effective From for {{ $employee->name }}" @unless($canManage) disabled @endunless>
                            </td>
                            @foreach($heads as $head)
                                @php
                                    $cell = $row['cells'][$head->id] ?? ['value' => '', 'type' => 'amount'];
                                    $percent = $cell['type'] === 'percent';
                                    $otherCategory = in_array($head->id, $row['other_heads'] ?? [], true);
                                @endphp
                                <td class="{{ $head->isAdd() ? '' : 'quick-salary-deduct' }}" data-qs-col="{{ $head->id }}">
                                    <div class="input-group input-group-sm flex-nowrap">
                                        <input type="number" min="0" step="0.01" class="form-control quick-salary-input text-end"
                                            value="{{ $cell['value'] === '' ? '' : (float) $cell['value'] }}" placeholder="0"
                                            data-qs-head="{{ $head->id }}" data-code="{{ $head->code }}" data-var="{{ $head->variable() }}" data-add="{{ $head->isAdd() ? 1 : 0 }}"
                                            data-type="{{ $cell['type'] }}" data-original="{{ $cell['value'] === '' ? '' : (float) $cell['value'] }}"
                                            aria-label="{{ $head->name }} of {{ $employee->name }}" @if(! $canManage || $otherCategory) disabled @endif
                                            @if($otherCategory) title="{{ __('messages.salary_master.head_other_category', ['head' => $head->name]) }}" @endif>
                                        @if($percent)<span class="input-group-text" title="% of Basic">%</span>@endif
                                    </div>
                                </td>
                            @endforeach
                            {{-- Worked out from the row as you type (PF type / ESIC choice come from the employee); never typed here. --}}
                            <td class="text-end text-nowrap quick-salary-cut" data-qs-pf title="{{ $row['pf']['on'] ? $row['pf']['label'] : 'PF not applicable for this employee' }}">{{ $row['pf']['on'] ? '' : 'No' }}</td>
                            <td class="text-end text-nowrap quick-salary-cut" data-qs-esic title="{{ $row['esic']['on'] ? $row['esic']['label'] : 'ESIC not applicable for this employee' }}">{{ $row['esic']['on'] ? '' : 'No' }}</td>
                            <td class="text-end fw-semibold text-nowrap quick-salary-cut" data-qs-cut>0.00</td>
                            <td class="text-end fw-bold text-nowrap quick-salary-net" data-qs-net>0.00</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 7 + $heads->count() }}" class="text-center text-muted py-5">No working employee.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
    <div class="card-footer small text-muted" data-qs-count></div>
</div>

{{-- Asked each time the page opens: only the chosen columns are shown, so other heads are not changed by mistake.
     Closing it (× or Show all) keeps every column. --}}
<div class="modal fade" id="quickSalaryColumnsModal" tabindex="-1" aria-labelledby="quickSalaryColumnsTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false" data-qs-columns-modal>
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content quick-salary-columns-modal">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="quickSalaryColumnsTitle"><i class="ti ti-columns me-1"></i> Which columns do you want to change?</h5>
                    <div class="small text-muted mt-1">Only the chosen heads are shown, so the others cannot be changed by mistake. Change it any time with <strong>Columns</strong> at the top.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close and show all columns" title="Close (all columns)" data-qs-col-show-all></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <button type="button" class="btn btn-sm btn-label-primary" data-qs-pick-all><i class="ti ti-checks me-1"></i> Select all</button>
                    <button type="button" class="btn btn-sm btn-label-secondary" data-qs-pick-none><i class="ti ti-square me-1"></i> Clear</button>
                    <span class="ms-auto small text-muted" data-qs-pick-count>0 chosen</span>
                </div>
                <div class="row g-3">
                    @foreach($headGroups as $group => $groupHeads)
                        @if($groupHeads->isNotEmpty())
                            <div class="col-md-6">
                                <div class="border rounded h-100 quick-salary-columns-group {{ $group === 'Add' ? 'is-add' : 'is-deduct' }}">
                                    <div class="px-3 py-2 border-bottom fw-semibold d-flex justify-content-between">
                                        <span>{{ $group === 'Add' ? 'Add (makes the gross)' : 'Deduct' }}</span>
                                        <span class="small text-muted fw-normal">{{ $groupHeads->count() }} heads</span>
                                    </div>
                                    <div class="p-2">
                                        @foreach($groupHeads as $head)
                                            <label class="form-check quick-salary-columns-item mb-0">
                                                <input type="checkbox" class="form-check-input" value="{{ $head->id }}" data-qs-pick>
                                                <span class="form-check-label">{{ $head->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal" data-qs-col-show-all>Show all columns</button>
                <button type="button" class="btn btn-primary" data-qs-pick-show><i class="ti ti-eye me-1"></i> Show chosen columns</button>
            </div>
        </div>
    </div>
</div>
