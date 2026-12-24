@php
    // A transferred salary shows the copy saved when it was transferred (App\Support\PayslipData).
    $slip = \App\Support\PayslipData::for($payrollEmployee);
    $person = $slip['employee'];
    $logoPath = $appSettings['logo_path'] ?? config('payroll.defaults.logo_path');
    $logoUrl = $payslipLogoUrl ?? ($logoPath ? asset($logoPath) : null);
    $days = function ($value) {
        return rtrim(rtrim(number_format((float) $value, 1), '0'), '.');
    };
    $money = function ($value) {
        return \App\Support\Money::format($value);
    };
    // Totals are always A earnings, B contributions, C deductions (0.00 when there is nothing); net = A - (B + C).
    $letters = ['earnings' => 'A', 'contributions' => 'B', 'deductions' => 'C'];
    $netFormula = 'A - (B + C)';
    $showActions = $showActions ?? true;
    // Detailed payslip (Payroll → Payslips, "Payslip details"): Other / Other Expense open into their heads.
    $details = $showDetails ?? false;
    // Employee, statutory numbers (PF / ESIC only when cut), bank: [label, value, extra class]; empty values dropped.
    $infoColumns = array_filter(array_map(function ($lines) {
        return array_values(array_filter($lines, function ($line) {
            return $line !== null && trim((string) $line[1]) !== '' && $line[1] !== '-';
        }));
    }, [
        [
            ['Employee ID', $person['code']],
            ['Name', $person['name'], ' keka-pair-name'],
            ['Designation', $person['designation']],
        ],
        [
            $slip['has_pf'] ? ['PF No.', $person['pf_number']] : null,
            $slip['has_pf'] ? ['UAN', $person['uan']] : null,
            ['PAN', $person['pan']],
            $slip['has_esic'] ? ['ESIC IP No.', $person['esic_ip']] : null,
        ],
        [
            ['Payment', ($person['payment_mode'] ?? null) ?: \App\Support\PayrollConstants::paymentModeOptions()[\App\Support\PayrollConstants::PAYMENT_BANK]],
            ['Bank', $person['bank']],
            ['A/c No.', $person['account']],
            ['IFSC', $person['ifsc']],
        ],
    ]));
    // A column with no line at all is left out. The others (and Attendance) are "auto": the numbers, bank and
    // attendance as wide as their lines, the employee column takes what is left (wrapping only when it must),
    // and any room to spare is shared out, so short columns end up about equal.
    $infoGrid = 'grid-template-columns: repeat(' . (count($infoColumns) + 1) . ', auto)';
@endphp

@if($showActions)
    <div class="d-flex justify-content-end gap-2 mb-3 payslip-actions">
        <button type="button" class="btn btn-sm btn-label-primary js-print-payslip">
            <i class="ti ti-printer me-1"></i> Print
        </button>
        <a href="{{ route('payroll.employees.payslip.download', $payrollEmployee) }}" class="btn btn-sm btn-label-success">
            <i class="ti ti-download me-1"></i> Download
        </a>
    </div>
@endif

<div class="keka-payslip">
    {{-- Company in the centre on top, the month below it; the logo stays on the right. --}}
    <div class="keka-payslip-top">
        <div class="keka-top-side"></div>
        <div class="keka-company">
            <strong>{{ \App\Support\CompanyName::html($slip['company'], \App\Support\CompanyName::CASE_UPPER) }}</strong>
            <h2><span>{{ __('messages.payslip.title') }}</span> {{ $slip['period'] }}</h2>
        </div>
        <div class="keka-top-side keka-top-logo">
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $slip['company'] }}" class="keka-payslip-logo">
            @endif
        </div>
    </div>

    {{-- Up to four columns: the employee, the statutory numbers, the bank, the attendance (an empty one is left out). --}}
    <div class="keka-info-columns" style="{{ $infoGrid }}">
        {{-- A line with nothing in it (no PAN, no bank…) is left out; the other lines move up. --}}
        @foreach($infoColumns as $lines)
            <div class="keka-info-col">
                @foreach($lines as $line)
                    <div class="keka-pair{{ $line[2] ?? '' }}"><label>{{ $line[0] }}</label><span>{{ $line[1] }}</span></div>
                @endforeach
            </div>
        @endforeach
        {{-- Attendance of the month: working days, each leave, absent and the days paid. --}}
        <div class="keka-info-col">
            <div class="keka-pair"><label>{{ __('messages.payslip.month_days') }}</label><span>{{ $days($slip['days']['month']) }}</span></div>
            @if($slip['days']['before_joining'] > 0)
                <div class="keka-pair"><label>{{ __('messages.payslip.before_joining_days') }}</label><span>{{ $days($slip['days']['before_joining']) }}</span></div>
            @endif
            {{-- All leave types together (EL + CL + ML…) in one line. --}}
            <div class="keka-pair"><label>{{ __('messages.payslip.leave_days') }}</label><span>{{ $days(array_sum($slip['days']['leave'])) }}</span></div>
            <div class="keka-pair"><label>{{ __('messages.payslip.absent_days') }}</label><span>{{ $days($slip['days']['absent']) }}</span></div>
            <div class="keka-pair keka-pair-total"><label>{{ __('messages.payslip.days_paid') }}</label><span>{{ $days($slip['days']['paid']) }}</span></div>
        </div>
    </div>

    <h4 class="keka-section-title">{{ __('messages.payslip.salary_details') }}</h4>
    {{-- Four columns: the fixed salary, earnings, contributions and deductions, net payable (narrow). --}}
    <div class="keka-salary-columns">
        {{-- The fixed monthly amount of each head shown under Earnings (Earnings = earned for the days paid). --}}
        <div class="keka-salary-panel">
            <h5>{{ __('messages.payslip.salary') }}</h5>
            @foreach($slip['salary']['lines'] as $entry)
                @if($entry['amount'] === null)
                    <div class="keka-line"><span>{{ $entry['name'] }}</span><strong>-</strong></div>
                @else
                    @include('payroll.partials.payslip-line', ['entry' => $entry, 'money' => $money, 'details' => $details])
                @endif
            @endforeach
            <div class="keka-line keka-total"><span>{{ __('messages.payslip.total_salary') }}</span><strong>{{ $money($slip['salary']['total']) }}</strong></div>
        </div>

        <div class="keka-salary-panel">
            <h5>{{ __('messages.payslip.earnings') }} ({{ $letters['earnings'] }})</h5>
            @foreach($slip['earnings'] as $entry)
                @include('payroll.partials.payslip-line', ['entry' => $entry, 'money' => $money, 'details' => $details])
            @endforeach
            <div class="keka-line keka-total"><span>{{ __('messages.payslip.total_earnings', ['letter' => $letters['earnings']]) }}</span><strong>{{ $money($slip['total_earnings']) }}</strong></div>
        </div>

        <div class="keka-salary-panel">
            <h5>{{ __('messages.payslip.contributions') }} ({{ $letters['contributions'] }})</h5>
            @foreach($slip['contributions'] as $entry)
                @include('payroll.partials.payslip-line', ['entry' => $entry, 'money' => $money, 'details' => $details])
            @endforeach
            <div class="keka-line keka-total"><span>{{ __('messages.payslip.total_contributions', ['letter' => $letters['contributions']]) }}</span><strong>{{ $money($slip['total_contributions']) }}</strong></div>

            <h5 class="mt-3">{{ __('messages.payslip.deductions') }} ({{ $letters['deductions'] }})</h5>
            @foreach($slip['deductions'] as $entry)
                @include('payroll.partials.payslip-line', ['entry' => $entry, 'money' => $money, 'details' => $details])
            @endforeach
            <div class="keka-line keka-total"><span>{{ __('messages.payslip.total_deductions', ['letter' => $letters['deductions']]) }}</span><strong>{{ $money($slip['total_deductions']) }}</strong></div>
        </div>

        {{-- Net payable: its heading like the other columns (centred) with the formula under it; the amount in the middle. --}}
        <div class="keka-salary-panel keka-net-panel">
            <h5 class="mb-0">{{ __('messages.payslip.net_heading') }}</h5>
            <div class="keka-net-formula">( {{ $netFormula }} )</div>
            <div class="keka-net-center">
                <div class="keka-net-amount">Rs. {{ $money($slip['net_pay']) }}</div>
            </div>
        </div>
    </div>

    {{-- "Net Salary in words : Rupees …" together in the middle. --}}
    <div class="keka-net-box keka-net-words">
        <span>{{ __('messages.payslip.net_in_words') }}</span> : <strong>{{ \App\Support\AmountInWords::payslip($slip['net_pay']) }}</strong>
    </div>

    {{-- Small line at the very bottom (screen, Print, PDF and Self Service alike). --}}
    <div class="keka-system-note">{{ __('messages.payslip.system_note') }}</div>
</div>
