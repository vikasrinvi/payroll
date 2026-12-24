@php
    $monthLabel = \Carbon\Carbon::createFromFormat('Y-m', $selectedMonth)->format('F Y');
    $shortMonthLabel = \Carbon\Carbon::createFromFormat('Y-m', $selectedMonth)->format('M Y');
    $attendanceUrl = route('attendance.index', ['month' => $selectedMonth]);
    // The checklist and the counts follow the Employee Category filter; Generate and Transfer All are for the whole month.
    $checklist = $checklist ?? $readiness;
@endphp
<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1">Salary Register @include('shared.page-help', ['key' => 'salary_register'])</h4>
        <p class="text-muted mb-0">Pick a month, check the list below, then generate and release salary.</p>
        @if($autoTask ?? null)
            {{-- Started by opening this page: followed in the task box; the register loads again when it is done. --}}
            <div class="small text-warning mt-1" data-track-task="{{ json_encode($autoTask) }}">
                <span class="spinner-border spinner-border-sm me-1"></span> Attendance or salary changed since {{ $monthLabel }} was calculated — recalculating the salaries not yet transferred…
            </div>
        @endif
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        {{-- Arrears / deductions of many salaries of this month in one sheet (its own permission). --}}
        @permission('quick_adjust.view')
            <a href="{{ route('payroll.quick-adjust', ['month' => $selectedMonth]) }}" data-ajax-link class="btn btn-label-primary">
                <i class="ti ti-bolt me-1"></i> Quick Arrears &amp; Deductions
            </a>
        @endpermission
        <form method="GET" action="{{ route('payroll.index') }}" class="d-flex gap-2 align-items-center">
            <input type="month" name="month" value="{{ $selectedMonth }}" max="{{ now()->format('Y-m') }}" class="form-control" aria-label="Salary month">
            <button type="submit" class="btn btn-primary">
                <i class="ti ti-calendar-search me-1"></i> View
            </button>
        </form>
    </div>
</div>

@php
    // Generate / Transfer All of this month wait for the month before: a popup with a way there, not a task that fails.
    $previousPending = $previousPending ?? null;
    $blockedAttributes = '';
    if ($previousPending) {
        $blockedText = __('messages.payroll.previous_month_pending', ['previous' => $previousPending['label'], 'count' => $previousPending['count'], 'month' => $monthLabel]);
        $blockedAttributes = 'data-blocked-title="' . e(__('messages.payroll.previous_month_title', ['previous' => $previousPending['label']])) . '"'
            . ' data-blocked-text="' . e($blockedText) . '"'
            . ' data-blocked-button="' . e(__('messages.payroll.previous_month_open', ['previous' => $previousPending['label']])) . '"'
            . ' data-blocked-url="' . e(route('payroll.index', ['month' => $previousPending['month']])) . '"';
    }
@endphp
@if($previousPending)
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
        <span><i class="ti ti-alert-triangle me-1"></i> {{ $blockedText }}</span>
        <a href="{{ route('payroll.index', ['month' => $previousPending['month']]) }}" data-ajax-link class="btn btn-sm btn-warning">{{ __('messages.payroll.previous_month_open', ['previous' => $previousPending['label']]) }}</a>
    </div>
@endif

<div class="card mb-4" id="registerChecklist" data-ajax-follow>
    <div class="card-header">
        <h5 class="mb-1">Before you generate salary for {{ $monthLabel }}</h5>
        <div class="text-muted">Green means ready. Fix anything orange first so salary comes out correct.
            @if($registerFilters['cat'] ?? [])
                <span class="badge bg-label-primary ms-1">{{ collect($registerFilters['cat'])->map(function ($key) use ($categoryOptions) { return $categoryOptions[$key] ?? $key; })->implode(', ') }}</span>
            @endif
        </div>
    </div>
    <div class="card-body">
        <ol class="payroll-checklist is-row list-unstyled mb-0" data-checklist-row>
            <li class="{{ $checklist['is_completed'] ? 'is-done' : 'is-todo' }}">
                <i class="ti {{ $checklist['is_completed'] ? 'ti-circle-check' : 'ti-clock' }}"></i>
                <div>
                    <strong>Month is over</strong>
                    <div class="text-muted">
                        {{ $checklist['is_completed'] ? 'Yes, salary can be generated.' : 'Salary can be generated only after the month ends.' }}
                    </div>
                </div>
            </li>
            <li class="{{ $checklist['missing_salary']->isEmpty() ? 'is-done' : 'is-todo' }}">
                <i class="ti {{ $checklist['missing_salary']->isEmpty() ? 'ti-circle-check' : 'ti-alert-triangle' }}"></i>
                <div>
                    <strong>Salary Master set for every employee</strong>
                    @if($checklist['missing_salary']->isEmpty())
                        <div class="text-muted">All {{ $checklist['eligible_count'] }} working employee(s) have a salary for this month.</div>
                    @else
                        <div class="text-muted checklist-clamp" title="{{ $checklist['missing_salary']->map(function ($employee) { return $employee->name . ' (' . $employee->employee_code . ')'; })->implode(', ') }}">
                            No salary entered for: {{ $checklist['missing_salary']->map(function ($employee) { return $employee->name . ' (' . $employee->employee_code . ')'; })->implode(', ') }}.
                            Their salary will not be generated.
                        </div>
                        <a href="{{ route('salary-master.index') }}" data-ajax-link class="btn btn-sm btn-label-warning mt-2"><i class="ti ti-cash me-1"></i> Open Salary Master</a>
                    @endif
                </div>
            </li>
            <li class="{{ $checklist['unmarked_days'] === 0 ? 'is-done' : 'is-todo' }}">
                <i class="ti {{ $checklist['unmarked_days'] === 0 ? 'ti-circle-check' : 'ti-alert-triangle' }}"></i>
                <div>
                    <strong>Attendance marked</strong>
                    @if($checklist['unmarked_days'] === 0)
                        <div class="text-muted">Every working day has attendance.</div>
                    @else
                        <div class="text-muted checklist-clamp" title="{{ $checklist['unmarked']->map(function ($row) { return $row['employee']->name . ': ' . $row['days']; })->implode(', ') }}">
                            {{ $checklist['unmarked_days'] }} working day(s) not marked —
                            {{ $checklist['unmarked']->map(function ($row) { return $row['employee']->name . ': ' . $row['days']; })->implode(', ') }}.
                            Salary is made only for employees whose every working day up to yesterday is marked (Quick Attendance can mark a whole month at once).
                        </div>
                        <a href="{{ $attendanceUrl }}" data-ajax-link class="btn btn-sm btn-label-warning mt-2"><i class="ti ti-calendar-check me-1"></i> Mark Attendance</a>
                    @endif
                </div>
            </li>
            <li class="{{ $checklist['pending_leaves'] === 0 ? 'is-done' : 'is-todo' }}">
                <i class="ti {{ $checklist['pending_leaves'] === 0 ? 'ti-circle-check' : 'ti-alert-triangle' }}"></i>
                <div>
                    <strong>Leave requests decided</strong>
                    @if($checklist['pending_leaves'] === 0)
                        <div class="text-muted">No leave is waiting for approval.</div>
                    @else
                        <div class="text-muted">{{ $checklist['pending_leaves'] }} leave request(s) still pending. Pending leave is not counted as paid leave.</div>
                        <a href="{{ route('leaves.applied') }}" data-ajax-link class="btn btn-sm btn-label-warning mt-2"><i class="ti ti-beach me-1"></i> Review Leaves</a>
                    @endif
                </div>
            </li>
        </ol>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-1">Employee Salary Settlement</h5>
            <div class="text-muted" id="registerCounts" data-ajax-follow>
                {{ $monthLabel }}
                @if($checklist['generated_count'] > 0)
                    · {{ $checklist['generated_count'] }} generated · {{ $checklist['released_count'] }} transferred (locked) · {{ $checklist['pending_release_count'] }} draft (editable)
                @endif
            </div>
        </div>
        @php
            // The month running now: salary can still be made (e.g. on the 30th) after a popup says the month is not over.
            $isRunningMonth = ! $isCompletedMonth && $selectedMonth === now()->format('Y-m');
            $monthEnds = \Carbon\Carbon::createFromFormat('Y-m', $selectedMonth)->endOfMonth()->format('d M Y');
            $incompleteNote = __('messages.payroll.month_incomplete_note', ['month' => $monthLabel, 'end' => $monthEnds, 'today' => now()->format('d M Y')]);
        @endphp
        @if($isCompletedMonth || $isRunningMonth)
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @if($isRunningMonth)
                    <span class="badge bg-label-warning" title="{{ $incompleteNote }}"><i class="ti ti-clock me-1"></i> Month not completed</span>
                @endif
                <form method="POST" action="{{ route('payroll.calculate') }}" data-ajax-form {!! $blockedAttributes !!}
                    @if($isRunningMonth) data-confirm-title="{{ __('messages.payroll.month_incomplete_title', ['month' => $monthLabel]) }}" data-confirm="{{ $incompleteNote }}" data-confirm-button="{{ __('messages.payroll.month_incomplete_button') }}" @endif>
                    @csrf
                    <input type="hidden" name="period_month" value="{{ $selectedMonth }}">
                    @if($isRunningMonth)<input type="hidden" name="allow_incomplete" value="1">@endif
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-calculator me-1"></i>
                        {{ $readiness['generated_count'] > 0 ? 'Recalculate / Add Missing' : 'Generate Salary' }}
                    </button>
                </form>
                @php
                    $toTransfer = $readiness['pending_release_count'] + $readiness['not_generated']->count();
                @endphp
                @if($toTransfer > 0)
                    <form method="POST" action="{{ route('payroll.release-all') }}" data-ajax-form {!! $blockedAttributes !!} data-confirm-title="{{ __('messages.confirm_titles.transfer_all') }}" data-confirm-irreversible data-confirm-button="{{ __('messages.confirm_buttons.transfer') }}"
                          data-confirm="{{ ($readiness['not_generated']->isNotEmpty()
                              ? __('messages.confirm.transfer_all_with_new', ['count' => $toTransfer, 'month' => $monthLabel, 'new' => $readiness['not_generated']->count()])
                              : __('messages.confirm.transfer_all', ['count' => $toTransfer, 'month' => $monthLabel])) . ($isRunningMonth ? ' ' . $incompleteNote : '') }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="period_month" value="{{ $selectedMonth }}">
                        @if($isRunningMonth)<input type="hidden" name="allow_incomplete" value="1">@endif
                        <button type="submit" class="btn btn-success">
                            <i class="ti ti-send me-1"></i> Transfer All ({{ $toTransfer }})
                        </button>
                    </form>
                @endif
                @php
                    // Untransfer All: the month's transferred salaries not untransferred before (each only once).
                    $canUndo = $can('payroll.untransfer')
                        ? $registerRows->filter(function ($row) { return (int) $row->status === \App\Support\PayrollConstants::PAYROLL_PAID && $row->untransferred_at === null; })
                        : collect();
                @endphp
                @if($canUndo->isNotEmpty())
                    <button type="button" class="btn btn-label-danger"
                        data-untransfer
                        data-verify-url="{{ route('payroll.untransfer-all.verify') }}"
                        data-untransfer-url="{{ route('payroll.untransfer-all') }}?{{ http_build_query(['month' => $selectedMonth]) }}"
                        data-month="{{ $selectedMonth }}"
                        data-who="all {{ $canUndo->count() }} transferred salaries of {{ $monthLabel }}"
                        data-confirm-text="{{ $canUndo->count() }} transferred salary(ies) of {{ $monthLabel }} (₹{{ \App\Support\Money::format($canUndo->sum('net_pay')) }}) go back to not transferred. Their amounts, payslips, loan EMIs and corrections stay exactly as paid, and they can then only be transferred again. Each salary can be untransferred only once."
                        title="Untransfer All – take every transferred salary of this month back (each only once; your password is asked)">
                        <i class="ti ti-arrow-back-up me-1"></i> Untransfer All ({{ $canUndo->count() }})
                    </button>
                @endif
            </div>
        @else
            <span class="badge bg-label-warning">Month not completed</span>
        @endif
    </div>
    @php
        $hasRegisterFilters = $registerFilters['search'] !== '' || $registerFilters['dept'] || $registerFilters['cat'] || $registerFilters['state'];
    @endphp
    @include('shared.form-info', ['class' => 'px-4', 'items' => [['Search', __('field_help.pages.filters.search')], ['Department', __('field_help.pages.filters.department')], ['Status', __('field_help.pages.filters.status')], ['Rows', __('field_help.pages.filters.rows')]]])
    <form method="GET" action="{{ route('payroll.index') }}" class="row g-2 align-items-end px-4 pb-3 filter-bar" data-ajax-get data-ajax-target="#registerList">
        <input type="hidden" name="month" value="{{ $selectedMonth }}">
        <div class="col-md-4 col-lg-3">
            <label class="form-label small mb-1" for="registerSearch">Search</label>
            <input type="search" id="registerSearch" name="search" value="{{ $registerFilters['search'] }}" class="form-control form-control-sm" placeholder="Name, employee ID / code or Sr. No." autocomplete="off">
        </div>
        <div class="col-6 col-md-3 col-lg-2">
            <label class="form-label small mb-1" for="registerDept">Department</label>
            <select id="registerDept" name="dept[]" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All departments">
                @foreach($departments as $id => $name)
                    <option value="{{ $id }}" {{ in_array((int) $id, $registerFilters['dept'], true) ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3 col-lg-2">
            <label class="form-label small mb-1" for="registerCategory">Employee Category</label>
            {{-- The empty value is always sent, so "nothing picked" means everyone (not the default category). --}}
            <input type="hidden" name="cat[]" value="">
            <select id="registerCategory" name="cat[]" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All categories">
                @foreach($categoryOptions as $id => $name)
                    <option value="{{ $id }}" {{ in_array((string) $id, $registerFilters['cat'], true) ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3 col-lg-2">
            <label class="form-label small mb-1" for="registerState">Status</label>
            <select id="registerState" name="state[]" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All">
                @foreach(['draft' => 'Draft (editable)', 'transferred' => 'Transferred', 'not_generated' => 'Not generated'] as $key => $label)
                    <option value="{{ $key }}" {{ in_array($key, $registerFilters['state'], true) ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2 col-lg-1">
            <label class="form-label small mb-1" for="registerPerPage">Rows</label>
            <select id="registerPerPage" name="per_page" class="form-select form-select-sm">
                @foreach(\App\Http\Controllers\PayrollRunController::REGISTER_PAGE_SIZES as $size)
                    <option value="{{ $size }}" {{ $registerFilters['per_page'] === $size ? 'selected' : '' }}>{{ $size }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-12 col-lg-2 d-flex gap-1">
            <a href="{{ route('payroll.index', ['month' => $selectedMonth, 'cat' => ['']]) }}" data-ajax-link class="btn btn-sm btn-label-secondary flex-fill"><i class="ti ti-filter-off me-1"></i> Clear</a>
        </div>
    </form>
    <div id="registerList">
    <div class="table-responsive table-fixed-height">
        <table data-sortable class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 4rem">Sr. No.</th>
                    <th>Employee</th>
                    <th>Gross</th>
                    <th>Deductions</th>
                    <th>Net Pay</th>
                    <th>PF</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @if(($isRunningMonth ?? false) && $readiness['generated_count'] === 0)
                    {{-- Running month, nothing made yet: no list, just why (Generate Salary above still works after its popup). --}}
                    <tr><td colspan="8" class="text-center py-5">
                        <i class="ti ti-clock-hour-4 text-warning d-block mb-2" style="font-size: 2rem;"></i>
                        <div class="fw-medium">{{ __('messages.payroll.month_incomplete_title', ['month' => $monthLabel]) }}</div>
                        <div class="text-muted small mt-1">{{ __('messages.payroll.month_incomplete_empty', ['month' => $monthLabel]) }}</div>
                    </td></tr>
                @else
                @forelse($registerPage as $entry)
                    @if($entry->is_salary_row)
                    @php
                        $payrollEmployee = $entry;
                        $employeePf = $payrollEmployee->items->firstWhere('component_name', 'Employee PF');
                        $employerPf = $payrollEmployee->items->firstWhere('component_name', 'Employer PF');
                        $pension = $payrollEmployee->items->firstWhere('component_name', 'Employer Pension');
                        $pfMeta = $employeePf ? ($employeePf->meta ?: []) : [];
                        // Days before joining are never earned: shown as less salary, not as a deduction.
                        $beforeJoining = $payrollEmployee->beforeJoiningAmount();
                        $earnedGross = $payrollEmployee->earnedGross();
                        // Monthly salary from Salary Master; shown when this month's pay differs from it.
                        $monthlyGross = $payrollEmployee->monthlyGross();
                        $deductedItems = $payrollEmployee->items->reject(function ($item) {
                            return $item->component_name === 'Before Joining Days (Not Payable)';
                        })->filter(function ($item) {
                            return in_array($item->meta['pay_treatment'] ?? ($item->component_type === 'deduction' ? 'employee_deduction' : 'company_cost_only'), ['employee_deduction', 'ctc_deduction'], true);
                        });
                        $isTransferred = $payrollEmployee->status === \App\Support\PayrollConstants::PAYROLL_PAID;
                        // Untransferred (once): kept as paid, can only be transferred again or corrected later.
                        $isUntransferred = $payrollEmployee->isUntransferred();
                        $canUntransfer = $isTransferred && $payrollEmployee->untransferred_at === null && $can('payroll.untransfer');
                        $manualItems = $payrollEmployee->items->filter(function ($item) {
                            return ! empty($item->meta['manual']);
                        });
                        // Shown under Net Pay: manual changes and corrections of earlier months settled here.
                        $noteItems = $payrollEmployee->items->filter(function ($item) {
                            return ! empty($item->meta['manual']) || ! empty($item->meta['adjustment_id']);
                        });
                        $rowCorrections = $corrections->where('employee_id', $payrollEmployee->employee_id)->where('from_month', $selectedMonth);
                        $manualEarning = $manualItems->firstWhere('component_type', 'earning');
                        $manualDeduction = $manualItems->firstWhere('component_type', 'deduction');
                        $adjustRecord = [
                            'extra_earning' => $manualEarning ? (float) $manualEarning->amount : 0,
                            'extra_earning_note' => $manualEarning ? ($manualEarning->meta['note'] ?? '') : '',
                            'extra_deduction' => $manualDeduction ? (float) $manualDeduction->amount : 0,
                            'extra_deduction_note' => $manualDeduction ? ($manualDeduction->meta['note'] ?? '') : '',
                        ];
                    @endphp
                    <tr>
                        {{-- 1, 2, 3… in the register's order (sequence number first), counted on from the earlier pages. --}}
                        <td class="fw-medium">{{ $registerPage->firstItem() + $loop->index }}</td>
                        <td>
                            <a href="{{ route('employees.history', $payrollEmployee->employee) }}" data-ajax-link class="fw-medium">{{ optional($payrollEmployee->employee)->name }}</a>
                            <div class="text-muted">{{ optional($payrollEmployee->employee)->employee_code }}</div>
                        </td>
                        <td>
                            {{ \App\Support\Money::format($earnedGross) }}
                            @if(abs($earnedGross - $monthlyGross) >= 0.01)
                                <div class="small text-warning">Monthly salary {{ \App\Support\Money::format($monthlyGross) }} · paid {{ rtrim(rtrim(number_format((float) $payrollEmployee->payable_days, 1), '0'), '.') }} of {{ rtrim(rtrim(number_format((float) $payrollEmployee->payable_days + (float) $payrollEmployee->lop_days, 1), '0'), '.') }} days</div>
                            @endif
                            <div class="small text-muted">Basic {{ \App\Support\Money::format($payrollEmployee->monthlyRate('basic')) }} · DA {{ \App\Support\Money::format($payrollEmployee->monthlyRate('da')) }} · Other {{ \App\Support\Money::format($payrollEmployee->payslipEarnings()['monthly']['other']) }}</div>
                        </td>
                        <td>
                            {{ \App\Support\Money::format((float) $payrollEmployee->total_deductions - $beforeJoining) }}
                            <div class="small text-muted">
                                @foreach($deductedItems as $item)
                                    {{ $item->component_name }}: {{ \App\Support\Money::format($item->amount) }}@if(($item->meta['pay_treatment'] ?? null) === 'ctc_deduction') CTC @endif @if(! $loop->last), @endif
                                @endforeach
                            </div>
                        </td>
                        <td>
                            <strong>{{ \App\Support\Money::format($payrollEmployee->net_pay) }}</strong>
                            @foreach($noteItems as $item)
                                <div class="small">
                                    <span class="badge bg-label-{{ $item->component_type === 'earning' ? 'success' : 'danger' }}">
                                        {{ $item->component_type === 'earning' ? '+' : '−' }} {{ \App\Support\Money::format($item->amount) }}
                                    </span>
                                    <span class="text-muted">{{ $item->component_name }}{{ ! empty($item->meta['note']) ? ': ' . $item->meta['note'] : '' }}</span>
                                </div>
                            @endforeach
                            @foreach($rowCorrections as $correction)
                                <div class="small">
                                    <span class="badge bg-label-{{ $correction->amount >= 0 ? 'success' : 'danger' }}"><i class="ti ti-arrow-forward-up me-1"></i>{{ $correction->amount >= 0 ? '+' : '−' }} {{ \App\Support\Money::format(abs($correction->amount)) }}</span>
                                    <span class="text-muted">in {{ $correction->apply_month_label }}: {{ $correction->reason }}</span>
                                </div>
                            @endforeach
                        </td>
                        <td>
                            @if($payrollEmployee->pf_applicable_snapshot)
                                <span class="badge bg-label-info">Employee {{ \App\Support\Money::format((float) optional($employeePf)->amount) }}</span>
                                <div class="small text-muted">Employer: {{ \App\Support\Money::format((float) optional($employerPf)->amount + (float) optional($pension)->amount) }} · wage {{ \App\Support\Money::format((float) ($pfMeta['pf_wage'] ?? 0)) }}</div>
                            @else
                                <span class="badge bg-label-secondary">Not applicable</span>
                            @endif
                            <div class="small text-muted">ESIC: {{ $payrollEmployee->esic_applicable_snapshot ? 'Yes' : 'No' }} · TDS: {{ $payrollEmployee->income_tax_applicable_snapshot ? 'Yes' : 'No' }}</div>
                        </td>
                        <td>
                            @if($isTransferred)
                                <span class="badge bg-label-success"><i class="ti ti-lock me-1"></i> Transferred</span>
                                <div class="small text-muted">{{ optional($payrollEmployee->settled_at)->format('d M Y, h:i A') }}</div>
                                @if($payrollEmployee->untransferred_at)
                                    <div class="small text-muted" title="Untransferred once on {{ $payrollEmployee->untransferred_at->format('d M Y, h:i A') }}; it cannot be untransferred again.">Untransferred once before</div>
                                @endif
                            @elseif($isUntransferred)
                                <span class="badge bg-label-danger"><i class="ti ti-arrow-back-up me-1"></i> Untransferred</span>
                                <div class="small text-muted">{{ $payrollEmployee->untransferred_at->format('d M Y, h:i A') }} · amounts kept as paid</div>
                            @else
                                <span class="badge bg-label-warning"><i class="ti ti-pencil me-1"></i> Draft</span>
                                <div class="small text-muted">Can still be changed</div>
                            @endif
                        </td>
                        <td>
                            {{-- Icon buttons; the name shows on hover (title). --}}
                            @if($isTransferred)
                                <div class="d-flex flex-nowrap gap-1">
                                    <a href="{{ route('payroll.employees.payslip.download', $payrollEmployee) }}" class="btn btn-sm btn-icon btn-label-success" title="Payslip – download" aria-label="Download payslip">
                                        <i class="ti ti-download"></i>
                                    </a>
                                    @permission('payroll.calculate')
                                        <button type="button" class="btn btn-sm btn-icon btn-label-warning js-salary-correction" aria-label="Correct salary"
                                            data-modal-id="salaryCorrectionModal"
                                            data-title="Correct salary of {{ optional($payrollEmployee->employee)->name }} – {{ $shortMonthLabel }}"
                                            data-difference-url="{{ route('payroll.employees.correction', $payrollEmployee) }}"
                                            data-action="{{ route('payroll.employees.correction.store', $payrollEmployee) }}?{{ http_build_query($registerQuery + ['month' => $selectedMonth]) }}"
                                            title="Correct – paid too much or too little? Settle the difference in a later month">
                                            <i class="ti ti-arrows-diff"></i>
                                        </button>
                                    @endpermission
                                    @if($canUntransfer)
                                        {{-- Untransfer (once): password check, then the confirm popup (public/js/payroll-ajax.js). --}}
                                        <button type="button" class="btn btn-sm btn-icon btn-label-danger" aria-label="Untransfer salary"
                                            data-untransfer
                                            data-verify-url="{{ route('payroll.employees.untransfer.verify', $payrollEmployee) }}"
                                            data-untransfer-url="{{ route('payroll.employees.untransfer', $payrollEmployee) }}?{{ http_build_query($registerQuery + ['month' => $selectedMonth]) }}"
                                            data-name="{{ optional($payrollEmployee->employee)->name }}"
                                            data-amount="{{ \App\Support\Money::format($payrollEmployee->net_pay) }}"
                                            title="Untransfer – take this salary back from transfer (only once; your password is asked)">
                                            <i class="ti ti-arrow-back-up"></i>
                                        </button>
                                    @endif
                                </div>
                            @elseif($isUntransferred)
                                {{-- Kept as paid: only Transfer again, or a correction in a later month. --}}
                                <div class="d-flex flex-nowrap gap-1">
                                    @permission('payroll.calculate')
                                        <button type="button" class="btn btn-sm btn-icon btn-label-warning js-salary-correction" aria-label="Correct salary"
                                            data-modal-id="salaryCorrectionModal"
                                            data-title="Correct salary of {{ optional($payrollEmployee->employee)->name }} – {{ $shortMonthLabel }}"
                                            data-difference-url="{{ route('payroll.employees.correction', $payrollEmployee) }}"
                                            data-action="{{ route('payroll.employees.correction.store', $payrollEmployee) }}?{{ http_build_query($registerQuery + ['month' => $selectedMonth]) }}"
                                            title="Correct – paid too much or too little? Settle the difference in a later month">
                                            <i class="ti ti-arrows-diff"></i>
                                        </button>
                                        <form method="POST" action="{{ route('payroll.employees.settle', $payrollEmployee) }}?{{ http_build_query($registerQuery + ['month' => $selectedMonth]) }}" data-ajax-form data-confirm-title="{{ __('messages.confirm_titles.transfer_one') }}" data-confirm-button="{{ __('messages.confirm_buttons.transfer') }}"
                                              data-confirm="{{ __('messages.confirm.transfer_one', ['amount' => \App\Support\Money::format($payrollEmployee->net_pay), 'name' => optional($payrollEmployee->employee)->name]) }}">
                                            @csrf
                                            @method('PUT')
                                            <button type="submit" class="btn btn-sm btn-icon btn-success" title="Transfer again – with the same amounts" aria-label="Transfer salary again">
                                                <i class="ti ti-send"></i>
                                            </button>
                                        </form>
                                    @endpermission
                                </div>
                            @else
                                <div class="d-flex flex-nowrap gap-1">
                                    <button type="button" class="btn btn-sm btn-icon btn-label-primary js-sheet-edit" aria-label="Edit salary"
                                        data-modal-id="payrollAdjustModal"
                                        data-title="Edit salary of {{ optional($payrollEmployee->employee)->name }}"
                                        data-action="{{ route('payroll.employees.adjust', $payrollEmployee) }}?{{ http_build_query($registerQuery + ['month' => $selectedMonth]) }}"
                                        data-record='@json($adjustRecord)'
                                        title="Edit – add arrears / incentive or an extra deduction">
                                        <i class="ti ti-pencil"></i>
                                    </button>
                                    <form method="POST" action="{{ route('payroll.employees.recalculate', $payrollEmployee) }}?{{ http_build_query($registerQuery + ['month' => $selectedMonth]) }}" data-ajax-form>
                                        @csrf
                                        @method('PUT')
                                        <button type="submit" class="btn btn-sm btn-icon btn-label-secondary" title="Recalculate – with the latest attendance, leave and salary master (manual changes are kept)" aria-label="Recalculate salary">
                                            <i class="ti ti-refresh"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('payroll.employees.settle', $payrollEmployee) }}?{{ http_build_query($registerQuery + ['month' => $selectedMonth]) }}" data-ajax-form data-confirm-title="{{ __('messages.confirm_titles.transfer_one') }}" data-confirm-irreversible data-confirm-button="{{ __('messages.confirm_buttons.transfer') }}"
                                          data-confirm="{{ __('messages.confirm.transfer_one', ['amount' => \App\Support\Money::format($payrollEmployee->net_pay), 'name' => optional($payrollEmployee->employee)->name]) }}">
                                        @csrf
                                        @method('PUT')
                                        <button type="submit" class="btn btn-sm btn-icon btn-success" title="Transfer – pay this salary (locks it)" aria-label="Transfer salary">
                                            <i class="ti ti-send"></i>
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                    @else
                    @php
                        $employee = $entry;
                        $hasNoSalary = $readiness['missing_salary']->contains('id', $employee->id);
                    @endphp
                    <tr class="table-light">
                        <td class="fw-medium">{{ $registerPage->firstItem() + $loop->index }}</td>
                        <td>
                            <a href="{{ route('employees.history', $employee) }}" data-ajax-link class="fw-medium">{{ $employee->name }}</a>
                            <div class="text-muted">{{ $employee->employee_code }}</div>
                        </td>
                        <td colspan="5" class="text-muted">
                            @if($hasNoSalary)
                                <i class="ti ti-alert-triangle text-warning me-1"></i> No salary entered in Salary Master for {{ $monthLabel }}, so salary cannot be generated.
                            @elseif(! $isCompletedMonth)
                                Salary can be generated after {{ $monthLabel }} ends.
                            @else
                                Salary not generated yet. Click Generate for only this employee, or "{{ $readiness['generated_count'] > 0 ? 'Recalculate / Add Missing' : 'Generate Salary' }}" for everyone.
                            @endif
                        </td>
                        <td>
                            @if($hasNoSalary)
                                <a href="{{ route('salary-master.index') }}" data-ajax-link class="btn btn-sm btn-icon btn-label-warning" title="Add Salary – enter it in Salary Master" aria-label="Add salary"><i class="ti ti-cash-banknote"></i></a>
                            @elseif(! $isCompletedMonth)
                                <span class="badge bg-label-warning">Wait till month end</span>
                            @elseif($can('payroll.calculate'))
                                <form method="POST" action="{{ route('payroll.employees.generate', $employee) }}?{{ http_build_query($registerQuery + ['month' => $selectedMonth]) }}" data-ajax-form class="d-inline">
                                    @csrf
                                    <input type="hidden" name="period_month" value="{{ $selectedMonth }}">
                                    <button type="submit" class="btn btn-sm btn-icon btn-label-primary" title="Generate – the salary of only this employee" aria-label="Generate salary">
                                        <i class="ti ti-calculator"></i>
                                    </button>
                                </form>
                            @else
                                <span class="badge bg-label-secondary">Not generated</span>
                            @endif
                        </td>
                    </tr>
                    @endif
                @empty
                    <tr><td colspan="8" class="text-center text-muted">
                        {{ $hasRegisterFilters ? 'No employee matches the search / filters.' : 'No working employee had joined by this month.' }}
                    </td></tr>
                @endforelse
                @endif
            </tbody>
        </table>
    </div>
    {{-- No paging under the "month not completed" message (nothing is listed then). --}}
    @if($registerPage->total() > 0 && ! (($isRunningMonth ?? false) && $readiness['generated_count'] === 0))
        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2" data-ajax-pages="#registerList">
            <small class="text-muted">Showing {{ $registerPage->firstItem() }}–{{ $registerPage->lastItem() }} of {{ $registerPage->total() }}</small>
            {{ $registerPage->onEachSide(1)->links() }}
        </div>
    @endif
    </div>
</div>

@if($corrections->isNotEmpty())
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Salary corrections — {{ $shortMonthLabel }}</h5>
            <small class="text-muted">Transferred salary that was too much or too little, paid extra or recovered in a later month's salary. When attendance, leave or salary of a transferred month changes, the system adds it here by itself (Auto).</small>
        </div>
        <div class="table-responsive">
            <table data-sortable class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>Employee</th><th>Salary of</th><th>Settled in</th><th>Status</th><th>Amount</th><th>Reason</th><th>By</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach($corrections as $correction)
                        <tr>
                            <td>{{ optional($correction->employee)->name }}<div class="text-muted small">{{ optional($correction->employee)->employee_code }}</div></td>
                            <td>{{ $correction->from_month_label }}</td>
                            <td>{{ $correction->apply_month_label }}</td>
                            <td>
                                @if($correction->is_settled)
                                    <span class="badge bg-label-success">Done</span>
                                @else
                                    <span class="badge bg-label-warning">Pending</span>
                                @endif
                            </td>
                            <td class="fw-medium text-{{ $correction->amount >= 0 ? 'success' : 'danger' }}">
                                {{ $correction->amount >= 0 ? 'Pay extra' : 'Recover' }} {{ \App\Support\Money::format(abs($correction->amount)) }}
                            </td>
                            <td>
                                @if($correction->is_auto)<span class="badge bg-label-info me-1" title="Made by the system: attendance, leave or salary changed after the salary was transferred">Auto</span>@endif
                                {{ $correction->reason }}
                            </td>
                            <td class="small text-muted">{{ optional($correction->creator)->name }}<div>{{ $correction->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</div></td>
                            <td>
                                @if(! $correction->is_settled && $can('payroll.calculate'))
                                    <form method="POST" action="{{ route('payroll.corrections.destroy', $correction) }}?{{ http_build_query($registerQuery + ['month' => $selectedMonth]) }}" data-ajax-form
                                          data-confirm="Remove the correction of {{ \App\Support\Money::format(abs($correction->amount)) }} for {{ optional($correction->employee)->name }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-icon btn-label-danger" title="Remove – delete this correction" aria-label="Remove correction"><i class="ti ti-trash"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="mb-4">
    <h4 class="mb-1">Payroll Runs</h4>
</div>

@include('shared.server-table', ['table' => $runsTable])

{{-- Untransfer, step 1: the user's own email and password (checked on the server, valid 5 minutes). Step 2 is the confirm popup. --}}
<div class="modal fade" id="untransferAuthModal" tabindex="-1" aria-labelledby="untransferAuthTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 26rem;">
        <form class="modal-content" data-untransfer-auth autocomplete="off">
            <div class="modal-header">
                <h5 class="modal-title" id="untransferAuthTitle"><i class="ti ti-shield-lock me-1 text-danger"></i> Confirm it is you</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">To untransfer <strong data-untransfer-name></strong>, type your own login email and password. A salary can be untransferred only once; its amounts stay exactly as paid.</p>
                <div class="mb-3">
                    <label class="form-label" for="untransferEmail">Email</label>
                    <input type="email" class="form-control" id="untransferEmail" name="email" required autocomplete="off">
                </div>
                <div class="mb-1">
                    <label class="form-label" for="untransferPassword">Password</label>
                    <input type="password" class="form-control" id="untransferPassword" name="password" required autocomplete="new-password">
                </div>
                <div class="invalid-feedback d-block" data-untransfer-error></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger" data-untransfer-check><i class="ti ti-lock-check me-1"></i> Check and continue</button>
            </div>
        </form>
    </div>
</div>

@include('shared.form-modal', [
    'modalId' => 'salaryCorrectionModal',
    'title' => 'Correct Salary',
    'storeAction' => route('payroll.index'),
    'fields' => [
        ['name' => 'summary', 'type' => 'note', 'label' => ''],
        ['name' => 'adjustment_type', 'label' => 'Correction', 'type' => 'select', 'class' => 'col-md-6', 'required' => true, 'options' => ['extra' => 'Pay extra (paid too little)', 'recover' => 'Recover (paid too much)']],
        ['name' => 'amount', 'label' => 'Amount', 'type' => 'number', 'class' => 'col-md-6', 'required' => true, 'min' => '0.01'],
        ['name' => 'apply_month', 'label' => 'Adjust in salary of', 'type' => 'month', 'class' => 'col-md-6', 'required' => true, 'help' => 'A month whose salary is not transferred yet.'],
        ['name' => 'reason', 'label' => 'Reason (shown on payslip)', 'type' => 'text', 'class' => 'col-md-6', 'required' => true, 'maxlength' => 150, 'placeholder' => 'e.g. 2 absent days were marked present'],
    ],
])

@include('shared.form-modal', [
    'modalId' => 'payrollAdjustModal',
    'title' => 'Edit Salary',
    'storeAction' => route('payroll.index'),
    'fields' => [
        ['name' => 'extra_earning', 'label' => 'Arrears / Incentive', 'type' => 'number', 'class' => 'col-md-4', 'default' => 0, 'help' => 'Added to this month\'s salary.'],
        ['name' => 'extra_earning_note', 'label' => 'Reason', 'type' => 'text', 'class' => 'col-md-8', 'placeholder' => 'e.g. Arrears for August increment', 'maxlength' => 150],
        ['name' => 'extra_deduction', 'label' => 'Other Deduction', 'type' => 'number', 'class' => 'col-md-4', 'default' => 0, 'help' => 'Cut from this month\'s salary.'],
        ['name' => 'extra_deduction_note', 'label' => 'Reason', 'type' => 'text', 'class' => 'col-md-8', 'placeholder' => 'e.g. Advance recovery', 'maxlength' => 150],
    ],
])

@include('shared.form-modal', [
    'modalId' => $tableConfig['modal_id'],
    'title' => 'Calculate Payroll',
    'storeAction' => route('payroll.calculate'),
    'fields' => $formFields,
])
