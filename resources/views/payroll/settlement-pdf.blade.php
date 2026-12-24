@php
    $money = function ($value) {
        return \App\Support\Money::format($value);
    };
    $employee = $settlement->employee;
    $meta = $settlement->meta ?: [];
    $service = $meta['service'] ?? ['years' => 0, 'months' => 0, 'days' => 0];
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Full &amp; Final Settlement - {{ $employee->name }}</title>
    <style>
        @page { size: A4; margin: 16mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #222; }
        .head { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #333; padding-bottom: 8px; margin-bottom: 12px; }
        .head img { max-height: 48px; }
        h1 { font-size: 18px; margin: 0; }
        h2 { font-size: 14px; margin: 4px 0 0; font-weight: normal; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        td, th { border: 1px solid #999; padding: 6px 8px; vertical-align: top; }
        th { background: #eee; text-align: left; }
        .amount { text-align: right; white-space: nowrap; width: 28%; }
        .note { color: #666; font-size: 11px; }
        .total td { font-weight: bold; font-size: 14px; }
        .info td { border: none; padding: 2px 8px 2px 0; }
        .sign { margin-top: 48px; display: flex; justify-content: space-between; }
        .sign div { border-top: 1px solid #333; padding-top: 4px; width: 30%; text-align: center; }
        .status { margin-bottom: 10px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="head">
        @if($logoUrl)<img src="{{ $logoUrl }}" alt="">@endif
        <div>
            <h1>{{ $company }}</h1>
            <h2>Full &amp; Final Settlement Statement</h2>
        </div>
    </div>

    <div class="status">{{ $settlement->isSettled() ? 'Settled on ' . $settlement->settled_at->timezone(config('payroll.display_timezone'))->format('d M Y') : 'DRAFT – not settled yet' }}</div>

    <table class="info">
        <tr><td>Employee</td><td><strong>{{ $employee->name }}</strong> ({{ $employee->employee_code }})</td><td>Department</td><td>{{ optional($employee->department)->name ?: '-' }}</td></tr>
        <tr><td>Date of joining</td><td>{{ optional($employee->joining_date)->format('d M Y') }}</td><td>Last working day</td><td>{{ $settlement->separation_date->format('d M Y') }}</td></tr>
        <tr><td>Service</td><td>{{ $service['years'] }} yr {{ $service['months'] }} mo {{ $service['days'] }} d</td><td>Designation</td><td>{{ $employee->designation ?: '-' }}</td></tr>
        <tr><td>Last monthly gross</td><td>{{ $money($settlement->monthly_gross) }}</td><td>Basic + DA</td><td>{{ $money($settlement->monthly_basic_da) }}</td></tr>
    </table>

    <table>
        <tr><th colspan="2">Payable to the employee</th></tr>
        <tr><td>Leave encashment<div class="note">{{ (float) $settlement->leave_days }} day(s) × {{ $money($meta['leave_day_rate'] ?? 0) }}</div></td><td class="amount">{{ $money($settlement->leave_encashment) }}</td></tr>
        <tr><td>Gratuity<div class="note">@if((float) $settlement->gratuity > 0)15/26 × {{ $money($settlement->monthly_basic_da) }} × {{ $settlement->gratuity_years }} year(s)@else Not payable @endif</div></td><td class="amount">{{ $money($settlement->gratuity) }}</td></tr>
        @if((float) $settlement->other_earnings > 0)
            <tr><td>Other earnings<div class="note">{{ $settlement->other_earnings_note }}</div></td><td class="amount">{{ $money($settlement->other_earnings) }}</td></tr>
        @endif
        <tr><td><strong>Total</strong></td><td class="amount"><strong>{{ $money($settlement->totalEarnings()) }}</strong></td></tr>

        <tr><th colspan="2">Recovered from the employee</th></tr>
        <tr><td>Notice period short<div class="note">{{ $meta['notice_short_days'] ?? 0 }} day(s) × {{ $money($meta['notice_day_rate'] ?? 0) }}</div></td><td class="amount">{{ $money($settlement->notice_recovery) }}</td></tr>
        <tr><td>Loan / advance balance</td><td class="amount">{{ $money($settlement->loan_recovery) }}</td></tr>
        @if((float) $settlement->other_deductions > 0)
            <tr><td>Other deductions<div class="note">{{ $settlement->other_deductions_note }}</div></td><td class="amount">{{ $money($settlement->other_deductions) }}</td></tr>
        @endif
        <tr><td><strong>Total</strong></td><td class="amount"><strong>{{ $money($settlement->totalDeductions()) }}</strong></td></tr>

        <tr class="total">
            <td>{{ (float) $settlement->net_payable < 0 ? 'Employee owes the company' : 'Net payable to the employee' }}</td>
            <td class="amount">{{ $money(abs((float) $settlement->net_payable)) }}</td>
        </tr>
        <tr><td colspan="2" class="note">In words: {{ \App\Support\AmountInWords::rupees(abs((float) $settlement->net_payable)) }}</td></tr>
    </table>

    @if($settlement->remarks)<p>Remarks: {{ $settlement->remarks }}</p>@endif
    <p class="note">The salary of the last month is paid separately through the Salary Register.</p>

    <div class="sign">
        <div>Prepared by</div>
        <div>Approved by</div>
        <div>Employee's signature</div>
    </div>
</body>
</html>
