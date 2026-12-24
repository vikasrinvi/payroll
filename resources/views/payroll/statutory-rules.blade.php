@php
    $rate = function ($value) {
        return rtrim(rtrim(number_format(((float) $value) * 100, 4), '0'), '.') . '%';
    };
@endphp

<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Payroll /</span> Statutory Rule Master @include('shared.page-help', ['key' => 'statutory_rules'])</h4>
    <p class="text-muted mb-0">How much PF and ESIC is cut, and on what salary.</p>
</div>

<div class="card mb-4">
    <div class="card-body small">
        <div class="fw-semibold mb-2"><i class="ti ti-help-circle me-1"></i>How it works</div>
        <ul class="mb-0 ps-3">
            <li><strong>PF</strong> is chosen per employee (Employees → PF): <em>No PF</em>, <em>12% on Basic + DA up to a limit</em> (e.g. ₹15,000 → max ₹1,800; ₹25,000 → max ₹3,000) or <em>12% on the full Basic + DA</em> (no limit). Each choice is one PF row below.</li>
            <li><strong>ESIC</strong> is Yes / No per employee. With Yes it is cut when the wage is within the ESIC limit below at the start of the contribution period (Apr – Sep, Oct – Mar), and then until that period ends (employee 0.75%, company 3.25%).</li>
            <li>To change a rate or limit for everyone, edit the row here. A rule with dates applies only to salary months inside those dates.</li>
        </ul>
    </div>
</div>

@include('shared.server-table', ['table' => $rulesTable])

@php
    $canManage = $can('payroll_rules.manage');
    // The wage basis form, with the salary parts to tick.
    $wageBasisFields = array_map(function (array $field) use ($wagePartOptions) {
        if (($field['name'] ?? null) === 'parts') {
            $field['options'] = $wagePartOptions;
        }

        return $field;
    }, config('payroll.forms.wage_basis'));
@endphp

{{-- Wage basis master: which salary parts a rule is worked on. --}}
<div class="card mt-4 rule-master-card">
    <div class="card-header rule-master-header">
        <div class="rule-master-title">
            <h5 class="mb-1">Wage Basis</h5>
            <div class="small text-muted">The salary a PF / ESIC rule (or the Leave Pay Rule) is worked on. Pick one in each rule above.</div>
        </div>
        @if($canManage)
            <button type="button" class="btn btn-sm btn-primary" data-open-create="wageBasisModal" data-title="Add Wage Basis">
                <i class="ti ti-plus me-1"></i> Add Wage Basis
            </button>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 rule-master-table">
            <thead>
                <tr><th>Name</th><th>Code</th><th>Worked on (salary parts added up)</th><th>Used by</th>@if($canManage)<th class="text-end">Actions</th>@endif</tr>
            </thead>
            <tbody>
                @foreach($wageBases as $basis)
                    @php $usedBy = $basis->rules_count + $basis->leave_pay_rules_count; @endphp
                    <tr>
                        <td class="fw-medium text-nowrap">{{ $basis->name }}</td>
                        <td><code class="text-muted">{{ $basis->code }}</code></td>
                        <td>
                            @foreach(array_filter(array_map('trim', explode('+', $basis->partsLabel()))) as $part)
                                <span class="badge bg-label-primary me-1 mb-1">{{ $part }}</span>
                            @endforeach
                        </td>
                        <td class="text-nowrap">
                            <span class="badge {{ $usedBy ? 'bg-label-info' : 'bg-label-secondary' }}">{{ $usedBy }} rule(s)</span>
                        </td>
                        @if($canManage)
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                                    data-modal-id="wageBasisModal"
                                    data-title="Edit Wage Basis"
                                    data-action="{{ route('payroll-rules.wage-bases.update', $basis) }}"
                                    data-record='@json(['code' => $basis->code, 'name' => $basis->name, 'parts' => $basis->parts])'>
                                    <i class="text-primary ti ti-pencil"></i>
                                </button>
                                @if($basis->rules_count + $basis->leave_pay_rules_count === 0)
                                    <form method="POST" action="{{ route('payroll-rules.wage-bases.destroy', $basis) }}" data-ajax-form class="d-inline"
                                          data-confirm="Remove the wage basis &quot;{{ $basis->name }}&quot;?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-icon" title="Remove"><i class="text-danger ti ti-trash"></i></button>
                                    </form>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- Leave pay rule master: how a paid leave day is paid, by date. --}}
<div class="card mt-4 rule-master-card">
    <div class="card-header rule-master-header">
        <div class="rule-master-title">
            <h5 class="mb-1">Leave Pay Rule</h5>
            <div class="small text-muted">A paid leave day (CL / EL / ML…) is paid at the chosen salary parts ÷ these days. Every other paid day, and the other parts, are paid by calendar days. Absent days are not paid.</div>
        </div>
        @if($canManage)
            <button type="button" class="btn btn-sm btn-primary" data-open-create="leavePayRuleModal" data-title="Add Leave Pay Rule">
                <i class="ti ti-plus me-1"></i> Add Leave Pay Rule
            </button>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 rule-master-table">
            <thead>
                <tr><th>Name</th><th>A leave day is paid on</th><th>Applies</th><th title="Basic + DA 26,000 in a 30-day month, 1 paid leave day">Example</th>@if($canManage)<th class="text-end">Actions</th>@endif</tr>
            </thead>
            <tbody>
                @forelse($leavePayRules as $leaveRule)
                    @php
                        $isCurrent = $leaveRule->effective_from->lte(now()) && (! $leaveRule->effective_to || $leaveRule->effective_to->gte(now()->startOfDay()));
                        $ruleState = $isCurrent ? ['Current', 'success'] : ($leaveRule->effective_from->gt(now()) ? ['Upcoming', 'info'] : ['Ended', 'secondary']);
                        $leaveRecord = [
                            'name' => $leaveRule->name,
                            'day_basis' => $leaveRule->day_basis,
                            'wage_basis_id' => (string) $leaveRule->wage_basis_id,
                            'effective_from' => $leaveRule->effective_from->toDateString(),
                            'effective_to' => optional($leaveRule->effective_to)->toDateString(),
                        ];
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-medium">{{ $leaveRule->name }}</div>
                            <span class="badge bg-label-{{ $ruleState[1] }}">{{ $ruleState[0] }}</span>
                        </td>
                        <td class="text-nowrap">
                            <span class="badge bg-label-primary">{{ optional($leaveRule->wageBasis)->name }}</span>
                            <span class="mx-1">÷</span><strong>{{ $leaveRule->day_basis }}</strong> days
                        </td>
                        <td class="text-nowrap">{{ $leaveRule->periodLabel() }}</td>
                        <td class="text-nowrap">
                            <strong>₹{{ \App\Support\Money::format(26000 / $leaveRule->day_basis) }}</strong> a leave day
                            <div class="small text-muted">instead of ₹{{ \App\Support\Money::format(26000 / 30) }} (÷ 30)</div>
                        </td>
                        @if($canManage)
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                                    data-modal-id="leavePayRuleModal"
                                    data-title="Edit Leave Pay Rule"
                                    data-action="{{ route('payroll-rules.leave-pay.update', $leaveRule) }}"
                                    data-record='@json($leaveRecord)'>
                                    <i class="text-primary ti ti-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('payroll-rules.leave-pay.destroy', $leaveRule) }}" data-ajax-form class="d-inline"
                                      data-confirm="Remove the leave pay rule &quot;{{ $leaveRule->name }}&quot;? Salaries already generated keep their amounts; new calculations in its months pay leave days like other days.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-icon" title="Remove"><i class="text-danger ti ti-trash"></i></button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted">No rule: paid leave days are paid like any other day (÷ days in the month).</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Professional Tax slabs, by state: the monthly PT for the earned gross. --}}
<div class="card mt-4 rule-master-card" data-pt-slabs>
    <div class="card-header rule-master-header">
        <div class="rule-master-title">
            <h5 class="mb-1">Professional Tax</h5>
            <div class="small text-muted">PT is cut by the employee's Work State (Employees → Work State; blank = present address state), on the month's earned gross. A state with no slab here (e.g. Uttar Pradesh) has no PT. Check the amounts against your state's latest notification.</div>
        </div>
        @if($canManage)
            <button type="button" class="btn btn-sm btn-primary" data-open-create="ptSlabModal" data-title="Add PT Slab">
                <i class="ti ti-plus me-1"></i> Add PT Slab
            </button>
        @endif
    </div>
    @if($ptSlabs->isNotEmpty())
        {{-- Only one state's slabs (filtered on the page, nothing reloads). --}}
        <div class="px-4 pb-3 d-flex flex-wrap align-items-center gap-2">
            <select class="form-select form-select-sm" style="width: auto;" data-pt-state aria-label="State">
                <option value="">All states ({{ $ptSlabs->count() }})</option>
                @foreach($ptSlabs as $stateKey => $stateSlabs)
                    <option value="{{ $stateKey }}">{{ $stateSlabs->first()->stateName() }} ({{ $stateSlabs->count() }} slab{{ $stateSlabs->count() === 1 ? '' : 's' }})</option>
                @endforeach
            </select>
            <span class="small text-muted">{{ $ptSlabs->flatten()->count() }} slabs in {{ $ptSlabs->count() }} state(s)</span>
        </div>
    @endif
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 rule-master-table">
            <thead>
                <tr><th>For</th><th>Earned gross (month)</th><th class="text-end">PT / month</th><th>Applies</th>@if($canManage)<th class="text-end">Actions</th>@endif</tr>
            </thead>
            <tbody>
                @forelse($ptSlabs as $stateKey => $stateSlabs)
                    {{-- One heading row per state, its slabs under it. --}}
                    <tr class="rule-master-group" data-pt-row="{{ $stateKey }}">
                        <td colspan="{{ $canManage ? 5 : 4 }}"><i class="ti ti-map-pin me-1"></i>{{ $stateSlabs->first()->stateName() }} <span class="text-muted fw-normal small">· {{ $stateSlabs->count() }} slab{{ $stateSlabs->count() === 1 ? '' : 's' }}</span></td>
                    </tr>
                    @foreach($stateSlabs as $slab)
                        @php
                            $slabRecord = [
                                'state' => $slab->state,
                                'gender' => $slab->gender,
                                'min_gross' => (float) $slab->min_gross,
                                'max_gross' => $slab->max_gross === null ? null : (float) $slab->max_gross,
                                'monthly_amount' => (float) $slab->monthly_amount,
                                'special_month' => $slab->special_month,
                                'special_amount' => $slab->special_amount === null ? null : (float) $slab->special_amount,
                                'effective_from' => $slab->effective_from->toDateString(),
                                'effective_to' => optional($slab->effective_to)->toDateString(),
                            ];
                        @endphp
                        @php
                            $slabState = $slab->effective_from->gt(now()) ? ['Upcoming', 'info']
                                : ($slab->effective_to && $slab->effective_to->lt(now()->startOfDay()) ? ['Ended', 'secondary'] : ['Current', 'success']);
                            $for = $slab->gender === \App\Support\PayrollConstants::GENDER_FEMALE ? ['Women', 'bg-label-danger'] : ($slab->gender === \App\Support\PayrollConstants::GENDER_MALE ? ['Men', 'bg-label-info'] : ['Everyone', 'bg-label-secondary']);
                        @endphp
                        <tr data-pt-row="{{ $stateKey }}">
                            <td class="ps-4"><span class="badge {{ $for[1] }}">{{ $for[0] }}</span></td>
                            <td class="text-nowrap">{{ $slab->rangeLabel() }}</td>
                            <td class="text-end text-nowrap">
                                <strong>₹{{ \App\Support\Money::format($slab->monthly_amount) }}</strong>
                                @if($slab->special_month)
                                    <div class="small text-muted">₹{{ \App\Support\Money::format($slab->special_amount) }} in {{ \Carbon\Carbon::create(2000, $slab->special_month, 1)->format('F') }}</div>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ $slab->periodLabel() }} <span class="badge bg-label-{{ $slabState[1] }} ms-1">{{ $slabState[0] }}</span></td>
                            @if($canManage)
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                                        data-modal-id="ptSlabModal"
                                        data-title="Edit PT Slab"
                                        data-action="{{ route('payroll-rules.professional-tax.update', $slab) }}"
                                        data-record='@json($slabRecord)'>
                                        <i class="text-primary ti ti-pencil"></i>
                                    </button>
                                    <form method="POST" action="{{ route('payroll-rules.professional-tax.destroy', $slab) }}" data-ajax-form class="d-inline"
                                          data-confirm="Remove this {{ $slab->stateName() }} PT slab ({{ $slab->rangeLabel() }})? Salaries already generated keep their amounts.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-icon" title="Remove"><i class="text-danger ti ti-trash"></i></button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">No slab: Professional Tax is not cut.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@include('shared.form-modal', [
    'modalId' => $tableConfig['modal_id'],
    'title' => 'Add Statutory Rule',
    'storeAction' => route('payroll-rules.store'),
    'fields' => $formFields,
    'selectOptions' => ['wage_bases' => $wageBasisOptions],
])

@if($canManage)
    @include('shared.form-modal', [
        'modalId' => 'leavePayRuleModal',
        'title' => 'Add Leave Pay Rule',
        'storeAction' => route('payroll-rules.leave-pay.store'),
        'fields' => config('payroll.forms.leave_pay_rule'),
        'selectOptions' => ['wage_bases' => $wageBasisOptions],
    ])
    @include('shared.form-modal', [
        'modalId' => 'ptSlabModal',
        'title' => 'Add PT Slab',
        'storeAction' => route('payroll-rules.professional-tax.store'),
        'fields' => config('payroll.forms.professional_tax_slab'),
    ])
    @include('shared.form-modal', [
        'modalId' => 'wageBasisModal',
        'title' => 'Add Wage Basis',
        'storeAction' => route('payroll-rules.wage-bases.store'),
        'fields' => $wageBasisFields,
    ])
    {{-- "+" next to Wage Basis in the rule form. --}}
    @include('shared.quick-add-modal', [
        'type' => 'wage_basis',
        'title' => __('messages.wage_basis.quick_title'),
        'hint' => __('messages.wage_basis.quick_hint'),
        'action' => route('payroll-rules.wage-bases.store'),
        'fields' => $wageBasisFields,
    ])
@endif
