@php
    $canManage = $can('loans.manage');
    $money = function ($value) {
        return \App\Support\Money::format($value);
    };
    $statusClass = ['Active' => 'success', 'Recovered' => 'info', 'Paused' => 'warning', 'Closed' => 'secondary'];
@endphp

<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Payroll /</span> Loans &amp; Advances @include('shared.page-help', ['key' => 'loans'])</h4>
        <p class="text-muted mb-0">Money given to employees, taken back from salary by a monthly EMI.</p>
    </div>
    @if($canManage)
        <button type="button" class="btn btn-primary" data-open-create="loanModal" data-title="Give Loan / Advance">
            <i class="ti ti-plus me-1"></i> Give Loan / Advance
        </button>
    @endif
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-4">
        <div class="card"><div class="card-body">
            <div class="text-muted small">Given (open loans)</div>
            <div class="fw-semibold fs-5">{{ $money($totals['given']) }}</div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card"><div class="card-body">
            <div class="text-muted small">Still to recover</div>
            <div class="fw-semibold fs-5">{{ $money($totals['balance']) }}</div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card"><div class="card-body">
            <div class="text-muted small">EMI per month (active)</div>
            <div class="fw-semibold fs-5">{{ $money($totals['emi']) }}</div>
        </div></div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>Employee</th><th>Type</th><th class="text-end">Given</th><th class="text-end">EMI</th><th>From</th>
                    <th class="text-end">Recovered</th><th class="text-end">Balance</th><th>Status</th>
                    @if($canManage)<th class="text-end">Actions</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($loans as $loan)
                    @php
                        $label = $loan->statusLabel();
                        $months = $loan->recoveries->sortBy('month')->map(function ($recovery) use ($money) {
                            return $recovery->monthLabel() . ': ' . $money($recovery->amount);
                        })->implode(', ');
                        $record = [
                            'employee_id' => $loan->employee_id,
                            'loan_type' => $loan->loan_type,
                            'amount' => (float) $loan->amount,
                            'emi_amount' => (float) $loan->emi_amount,
                            'start_month' => $loan->start_month,
                            'given_on' => optional($loan->given_on)->toDateString(),
                            'status' => $loan->status,
                            'remarks' => $loan->remarks,
                        ];
                    @endphp
                    <tr>
                        <td>
                            <div class="fw-medium">{{ optional($loan->employee)->name }}</div>
                            <div class="small text-muted">{{ optional($loan->employee)->employee_code }}@if($loan->remarks) · {{ $loan->remarks }}@endif</div>
                        </td>
                        <td>{{ $loan->typeLabel() }}</td>
                        <td class="text-end text-nowrap">
                            {{ $money($loan->amount) }}
                            @if($loan->given_on)<div class="small text-muted">{{ $loan->given_on->format('d M Y') }}</div>@endif
                        </td>
                        <td class="text-end text-nowrap">{{ $money($loan->emi_amount) }}</td>
                        <td class="text-nowrap">{{ $loan->startLabel() }}</td>
                        <td class="text-end text-nowrap" @if($months) title="{{ $months }}" @endif>
                            {{ $money($loan->recovered()) }}
                            <div class="small text-muted">{{ $loan->recoveries->count() }} month(s)</div>
                        </td>
                        <td class="text-end text-nowrap fw-semibold">{{ $money($loan->balance()) }}</td>
                        <td><span class="badge bg-label-{{ $statusClass[$label] ?? 'secondary' }}">{{ $label }}</span></td>
                        @if($canManage)
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                                    data-modal-id="loanModal"
                                    data-title="Edit {{ $loan->typeLabel() }}"
                                    data-action="{{ route('loans.update', $loan) }}"
                                    data-record='@json($record)'>
                                    <i class="text-primary ti ti-pencil"></i>
                                </button>
                                <form method="POST" action="{{ route('loans.destroy', $loan) }}" data-ajax-form class="d-inline"
                                      data-confirm="Remove this {{ strtolower($loan->typeLabel()) }} of {{ optional($loan->employee)->name }}? Its EMI is taken out of unreleased salaries.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-icon" title="Remove"><i class="text-danger ti ti-trash"></i></button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">No loan or advance yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($canManage)
    @include('shared.form-modal', [
        'modalId' => 'loanModal',
        'title' => 'Give Loan / Advance',
        'storeAction' => route('loans.store'),
        'fields' => config('payroll.forms.employee_loan'),
        'selectOptions' => ['employees' => $employeeOptions],
    ])
@endif
