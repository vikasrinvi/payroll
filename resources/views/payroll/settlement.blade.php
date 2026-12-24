@php
    $money = function ($value) {
        return \App\Support\Money::format($value);
    };
    $canManage = $can('settlements.manage');
    $settled = $settlement && $settlement->isSettled();
    $meta = $figures['meta'] ?? [];
    $service = $meta['service'] ?? ['years' => 0, 'months' => 0, 'days' => 0];
@endphp

<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1">
            <a href="{{ route('settlements.index') }}" data-ajax-link class="text-muted fw-light">Full &amp; Final /</a>
            {{ $employee->name }}
        </h4>
        <p class="text-muted mb-0">
            {{ $employee->employee_code }} · {{ optional($employee->department)->name ?: 'No department' }} ·
            Joined {{ optional($employee->joining_date)->format('d M Y') }} ·
            Last working day {{ optional($employee->separation_date)->format('d M Y') ?: 'not set (worked out as of today)' }}
        </p>
    </div>
    <div class="d-flex gap-2">
        @if($settlement)
            <a href="{{ route('settlements.download', $employee) }}" class="btn btn-label-primary"><i class="ti ti-download me-1"></i> Statement (PDF)</a>
        @endif
        @if($canManage && $settlement && ! $settled)
            <form method="POST" action="{{ route('settlements.settle', $employee) }}" data-ajax-form
                  data-confirm="Mark the Full &amp; Final of {{ $employee->name }} as settled? It is locked after this and their open loans are closed.">
                @csrf
                <button type="submit" class="btn btn-success"><i class="ti ti-circle-check me-1"></i> Mark as Settled</button>
            </form>
        @endif
    </div>
</div>

@if($settled)
    <div class="alert alert-success">Settled on {{ $settlement->settled_at->timezone(config('payroll.display_timezone'))->format('d M Y, h:i A') }}@if($settlement->settledBy) by {{ $settlement->settledBy->name }}@endif. It cannot be changed.</div>
@endif
@if($pendingSalaries)
    <div class="alert alert-warning">Salary of {{ implode(', ', $pendingSalaries) }} is not transferred yet. Generate and transfer it in the Salary Register before settling; the Full &amp; Final does not include the month's salary.</div>
@endif
@if($error)
    <div class="alert alert-danger">{{ $error }}</div>
@endif

<div class="row g-4">
    @if(! $settled && $canManage)
        <div class="col-lg-5">
            <form method="POST" action="{{ route('settlements.save', $employee) }}" data-ajax-form class="card">
                @csrf
                <div class="card-header"><h5 class="mb-0">Details</h5></div>
                <div class="card-body row g-3">
                    <div class="col-12">
                        <label class="form-label" for="fnfLeaveDays">Leave days to encash</label>
                        <input type="number" step="0.5" min="0" class="form-control" id="fnfLeaveDays" name="leave_days" value="{{ $inputs['leave_days'] }}" required>
                        <div class="form-text">Unused EL of the year, filled in by itself. Paid at (Basic + DA) ÷ 26 a day.</div>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="fnfNoticeRequired">Notice period (days)</label>
                        <input type="number" min="0" class="form-control" id="fnfNoticeRequired" name="notice_days_required" value="{{ $inputs['notice_days_required'] }}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="fnfNoticeServed">Notice served (days)</label>
                        <input type="number" min="0" class="form-control" id="fnfNoticeServed" name="notice_days_served" value="{{ $inputs['notice_days_served'] }}" required>
                        <div class="form-text">From the notice date. Short days are recovered at gross ÷ 30. Set the period to 0 to waive it.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="fnfGratuity">Gratuity</label>
                        <select class="form-select" id="fnfGratuity" name="gratuity_mode">
                            @foreach(['auto' => 'By the rule (after 5 years of service)', 'yes' => 'Pay (e.g. death / disablement)', 'no' => 'Do not pay'] as $value => $label)
                                <option value="{{ $value }}" @if(($inputs['gratuity_mode'] ?? 'auto') === $value) selected @endif>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-5">
                        <label class="form-label" for="fnfOtherEarnings">Other earnings (₹)</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="fnfOtherEarnings" name="other_earnings" value="{{ $inputs['other_earnings'] }}">
                    </div>
                    <div class="col-7">
                        <label class="form-label" for="fnfOtherEarningsNote">For</label>
                        <input type="text" maxlength="255" class="form-control" id="fnfOtherEarningsNote" name="other_earnings_note" value="{{ $inputs['other_earnings_note'] }}" placeholder="e.g. Arrears, incentive">
                    </div>
                    <div class="col-5">
                        <label class="form-label" for="fnfOtherDeductions">Other deductions (₹)</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="fnfOtherDeductions" name="other_deductions" value="{{ $inputs['other_deductions'] }}">
                    </div>
                    <div class="col-7">
                        <label class="form-label" for="fnfOtherDeductionsNote">For</label>
                        <input type="text" maxlength="255" class="form-control" id="fnfOtherDeductionsNote" name="other_deductions_note" value="{{ $inputs['other_deductions_note'] }}" placeholder="e.g. Company laptop not returned">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="fnfRemarks">Remarks</label>
                        <input type="text" maxlength="255" class="form-control" id="fnfRemarks" name="remarks" value="{{ $inputs['remarks'] }}">
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-between">
                    <button type="submit" class="btn btn-primary"><i class="ti ti-calculator me-1"></i> Work Out &amp; Save</button>
                </div>
            </form>
            @if($settlement)
                <form method="POST" action="{{ route('settlements.destroy', $employee) }}" data-ajax-form class="mt-2 text-end"
                      data-confirm="Remove this draft settlement?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-link text-danger">Remove draft</button>
                </form>
            @endif
        </div>
    @endif

    <div class="{{ ! $settled && $canManage ? 'col-lg-7' : 'col-12' }}">
        @if($figures)
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Settlement</h5>
                    @if(! $settlement)<span class="badge bg-label-secondary">Not saved yet</span>@elseif(! $settled)<span class="badge bg-label-warning">Draft</span>@endif
                </div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <tbody>
                            <tr class="table-light"><th colspan="2">Payable to the employee</th></tr>
                            <tr>
                                <td>Leave encashment<div class="small text-muted">{{ rtrim(rtrim(number_format((float) $figures['leave_days'], 2), '0'), '.') }} day(s) × {{ $money($meta['leave_day_rate'] ?? 0) }} (Basic + DA {{ $money($figures['monthly_basic_da']) }} ÷ 26)</div></td>
                                <td class="text-end">{{ $money($figures['leave_encashment']) }}</td>
                            </tr>
                            <tr>
                                <td>Gratuity<div class="small text-muted">
                                    Service {{ $service['years'] }} yr {{ $service['months'] }} mo {{ $service['days'] }} d ·
                                    @if((float) $figures['gratuity'] > 0)
                                        15/26 × {{ $money($figures['monthly_basic_da']) }} × {{ $figures['gratuity_years'] }} yr
                                    @else
                                        not payable{{ ($meta['gratuity_mode'] ?? 'auto') === 'no' ? ' (set to not pay)' : ' (less than 5 years)' }}
                                    @endif
                                </div></td>
                                <td class="text-end">{{ $money($figures['gratuity']) }}</td>
                            </tr>
                            @if((float) $figures['other_earnings'] > 0)
                                <tr><td>Other earnings<div class="small text-muted">{{ $figures['other_earnings_note'] }}</div></td><td class="text-end">{{ $money($figures['other_earnings']) }}</td></tr>
                            @endif
                            <tr class="table-light"><th colspan="2">Recovered from the employee</th></tr>
                            <tr>
                                <td>Notice period short<div class="small text-muted">{{ $meta['notice_short_days'] ?? 0 }} day(s) of {{ $figures['notice_days_required'] }} × {{ $money($meta['notice_day_rate'] ?? 0) }} (gross {{ $money($figures['monthly_gross']) }} ÷ 30)</div></td>
                                <td class="text-end">{{ $money($figures['notice_recovery']) }}</td>
                            </tr>
                            <tr>
                                <td>Loan / advance balance
                                    @foreach($meta['loans'] ?? [] as $loan)
                                        <div class="small text-muted">{{ $loan['type'] }} of {{ $money($loan['amount']) }}: {{ $money($loan['balance']) }} left</div>
                                    @endforeach
                                </td>
                                <td class="text-end">{{ $money($figures['loan_recovery']) }}</td>
                            </tr>
                            @if((float) $figures['other_deductions'] > 0)
                                <tr><td>Other deductions<div class="small text-muted">{{ $figures['other_deductions_note'] }}</div></td><td class="text-end">{{ $money($figures['other_deductions']) }}</td></tr>
                            @endif
                            <tr class="fw-bold fs-5">
                                <td>{{ (float) $figures['net_payable'] < 0 ? 'Employee owes the company' : 'Net payable' }}</td>
                                <td class="text-end">{{ $money(abs((float) $figures['net_payable'])) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                @if($figures['remarks'] ?? null)
                    <div class="card-footer small text-muted">Remarks: {{ $figures['remarks'] }}</div>
                @endif
            </div>
        @endif
    </div>
</div>
