@php
    $money = function ($amount) {
        return \App\Support\Money::format((float) $amount);
    };
    $latestItems = $latestPayroll ? $latestPayroll->items->groupBy('component_type') : collect();
    $leaveDeduction = $latestPayroll ? ($latestPayroll->items->firstWhere('component_name', 'Leave/Attendance Deduction') ?: $latestPayroll->items->firstWhere('component_name', 'Before Joining Days (Not Payable)')) : null;
    $leaveMeta = $leaveDeduction ? ($leaveDeduction->meta ?: []) : [];
    $employeeDeductions = $latestPayroll ? $latestPayroll->items->filter(function ($item) {
        // Days before joining are not earned salary, not a deduction.
        return $item->component_name !== 'Before Joining Days (Not Payable)'
            && ($item->meta['pay_treatment'] ?? ($item->component_type === 'deduction' ? 'employee_deduction' : null)) === 'employee_deduction';
    }) : collect();
    $ctcDeductions = $latestPayroll ? $latestPayroll->items->filter(function ($item) {
        return ($item->meta['pay_treatment'] ?? null) === 'ctc_deduction';
    }) : collect();
    $companyCostItems = $latestPayroll ? $latestPayroll->items->filter(function ($item) {
        return in_array($item->component_type, ['contribution', 'provision'], true)
            && ($item->meta['pay_treatment'] ?? 'company_cost_only') === 'company_cost_only';
    }) : collect();
    $salary = $currentSalary;
@endphp

<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Employees /</span> {{ $employee->name }}</h4>
        <p class="text-muted mb-0">{{ $employee->employee_code }} · {{ $employee->designation ?: 'No designation' }} · {{ optional($employee->department)->name ?: 'No department' }}</p>
    </div>
    <form method="GET" action="{{ route('employees.history', $employee) }}" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="month" name="month" value="{{ $selectedMonth }}" class="form-control">
        <button type="submit" class="btn btn-primary">
            <i class="ti ti-calendar-search me-1"></i> View
        </button>
        <a href="{{ route('attendance.index') }}" data-ajax-link class="btn btn-label-secondary">
            <i class="ti ti-arrow-left me-1"></i> Attendance
        </a>
    </form>
</div>

@php
    $statusDate = [
        // Active after probation: show when the probation ended (confirmed from the next day).
        \App\Support\PayrollConstants::EMPLOYEE_ACTIVE => ['Confirmed on', $employee->probation_end_date ? $employee->probation_end_date->copy()->addDay() : null],
        \App\Support\PayrollConstants::EMPLOYEE_PROBATION => ['Probation ends on', $employee->probation_end_date],
        \App\Support\PayrollConstants::EMPLOYEE_ON_NOTICE => ['Notice given on', $employee->notice_date],
        \App\Support\PayrollConstants::EMPLOYEE_SEPARATED => ['Separated on', $employee->separation_date],
    ][$employee->status] ?? null;
    $aadhaar = $employee->aadhaar_number ? 'XXXX XXXX ' . substr($employee->aadhaar_number, -4) : '-';
@endphp
<div class="card mb-4">
    <div class="card-body">
        <div class="row g-3 employee-profile-grid">
            <div class="col-6 col-md-3"><div class="small text-muted">Father's name</div><div class="fw-medium">{{ $employee->father_name ?: '-' }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Date of birth</div><div class="fw-medium">{{ optional($employee->date_of_birth)->format('d M Y') ?: '-' }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Aadhaar</div><div class="fw-medium">{{ $aadhaar }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Email</div><div class="fw-medium text-truncate">{{ $employee->email ?: '-' }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Joined on</div><div class="fw-medium">{{ optional($employee->joining_date)->format('d M Y') ?: '-' }}</div></div>
            <div class="col-6 col-md-3">
                <div class="small text-muted">Status</div>
                <div class="fw-medium">{{ \App\Support\PayrollConstants::employeeStatusLabel($employee->status) }}@if($statusDate && $statusDate[1]) <span class="text-muted small">· {{ $statusDate[0] }} {{ $statusDate[1]->format('d M Y') }}</span>@endif</div>
            </div>
            <div class="col-6 col-md-3"><div class="small text-muted">Mobile</div><div class="fw-medium">{{ $employee->mobile ?: '-' }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Gender</div><div class="fw-medium">{{ \App\Support\PayrollConstants::genderLabel($employee->gender) }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Grade / Category</div><div class="fw-medium">{{ optional($employee->grade)->name ?: '-' }} / {{ optional($employee->category)->name ?: '-' }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">PF / ESIC</div><div class="fw-medium">PF {{ ! $employee->categoryAllows('pf_applicable') ? 'No (category)' : ($employee->pfRule ? $employee->pfRule->pfLabel() : 'No') }} · ESIC {{ ! $employee->categoryAllows('esic_applicable') ? 'No (category)' : ($employee->esic_applicable ? 'Yes' : 'No') }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Weekly off</div><div class="fw-medium">{{ $employee->weekly_off_day !== null ? \App\Support\WeeklyOff::DAYS[$employee->weekly_off_day] : \App\Support\WeeklyOff::options()[''] }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Reports to</div><div class="fw-medium">{{ optional($employee->reportingTo)->name ?: '-' }}</div></div>
            <div class="col-6 col-md-3"><div class="small text-muted">Salary paid by</div><div class="fw-medium">{{ \App\Support\PayrollConstants::paymentModeLabel($employee->payment_mode) }}@if($employee->is_dealer_employee) <span class="badge bg-label-info ms-1">Dealer employee</span>@endif</div></div>
            <div class="col-12 col-md-6"><div class="small text-muted">Present address</div><div class="fw-medium">{{ $employee->address ?: '-' }}</div></div>
            <div class="col-12 col-md-6"><div class="small text-muted">Permanent address</div><div class="fw-medium">{{ $employee->permanent_address ?: '-' }}</div></div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-3 col-sm-6">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted mb-1">Gross Monthly</div>
            <h4 class="mb-0">{{ $salary ? $money($salary->gross_monthly) : 'Not set' }}</h4>
        </div></div>
    </div>
    <div class="col-lg-3 col-sm-6">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted mb-1">Basic Monthly</div>
            <h4 class="mb-0">{{ $salary ? $money($salary->basic_monthly) : 'Not set' }}</h4>
        </div></div>
    </div>
    <div class="col-lg-3 col-sm-6">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted mb-1">Latest Net Pay</div>
            <h4 class="mb-0">{{ $latestPayroll ? $money($latestPayroll->net_pay) : 'No payroll' }}</h4>
        </div></div>
    </div>
    <div class="col-lg-3 col-sm-6">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted mb-1">PF Rule</div>
            <h4 class="mb-0">12% upto {{ $money($pfRule['basic_ceiling']) }}</h4>
        </div></div>
    </div>
</div>

<div class="row g-4">
    <div class="{{ config('payroll.payroll_rules.bonus.enabled') ? 'col-xl-7' : 'col-12' }}">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">Salary Calculation Tree</h5></div>
            <div class="card-body employee-tree">
                <div class="tree-node">
                    <strong>Gross Salary</strong>
                    <span>{{ $salary ? $money($salary->gross_monthly) : 'Not set' }}</span>
                    <div class="tree-children">
                        @if($salary)
                            @foreach($salary->rates as $code => $rate)
                                <div><span>{{ $rate->head->name }}{{ $rate->head->isAdd() ? '' : ' (deduct)' }}</span><strong>{{ $money($salary->amount($code)) }}</strong></div>
                            @endforeach
                        @else
                            <div><span>Basic</span><strong>{{ $money(0) }}</strong></div>
                        @endif
                        <div><span>PF / ESIC / TDS</span><strong>{{ $salary && $salary->pf_applicable ? 'PF Yes' : 'PF No' }} · {{ $salary && $salary->esic_applicable ? 'ESIC Yes' : 'ESIC No' }} · {{ $salary && $salary->income_tax_applicable ? 'TDS Yes' : 'TDS No' }}</strong></div>
                    </div>
                </div>
                <div class="tree-node">
                    <strong>Attendance Basis</strong>
                    <span>{{ $selectedMonth }}</span>
                    <div class="tree-children">
                        <div><span>Working days</span><strong>{{ $monthSummary['working_days'] }}</strong></div>
                        <div><span>Salary start date</span><strong>{{ \Carbon\Carbon::parse($monthSummary['salary_start_date'])->format('d M Y') }}</strong></div>
                        <div><span>Before joining unpaid working days</span><strong>{{ number_format((float) $monthSummary['pre_joining_unpaid_days'], 1) }}</strong></div>
                        <div><span>Paid leave</span><strong>{{ number_format((float) $monthSummary['paid_leave_days'], 1) }}</strong></div>
                        <div><span>Unpaid/Absent</span><strong>{{ number_format((float) $monthSummary['unpaid_days'], 1) }}</strong></div>
                        <div><span>Payable days</span><strong>{{ number_format((float) $monthSummary['payable_days'], 1) }}</strong></div>
                        <div><span>Per day salary</span><strong>{{ $money($leaveMeta['per_day_salary'] ?? 0) }}</strong></div>
                        <div><span>Deduction formula</span><strong>{{ $leaveMeta['deduction_basis'] ?? 'Gross / working days x unpaid days' }}</strong></div>
                    </div>
                </div>
                <div class="tree-node">
                    <strong>Employee Deductions</strong>
                    <span>{{ $latestPayroll ? $money($employeeDeductions->sum('amount')) : 'No payroll run' }}</span>
                    <div class="tree-children">
                        @forelse($employeeDeductions as $item)
                            <div><span>{{ $item->component_name }}</span><strong>{{ $money($item->amount) }}</strong></div>
                        @empty
                            <div><span>No employee deduction generated</span><strong>{{ $money(0) }}</strong></div>
                        @endforelse
                    </div>
                </div>
                <div class="tree-node">
                    <strong>CTC Deductions</strong>
                    <span>{{ $latestPayroll ? $money($ctcDeductions->sum('amount')) : 'No payroll run' }}</span>
                    <div class="tree-children">
                        @forelse($ctcDeductions as $item)
                            <div><span>{{ $item->component_name }}</span><strong>{{ $money($item->amount) }}</strong></div>
                        @empty
                            <div><span>No CTC deduction generated</span><strong>{{ $money(0) }}</strong></div>
                        @endforelse
                    </div>
                </div>
                <div class="tree-node">
                    <strong>Company Cost Only</strong>
                    <span>{{ $money($companyCostItems->sum('amount')) }}</span>
                    <div class="tree-children">
                        @forelse($companyCostItems as $item)
                            <div><span>{{ $item->component_name }}</span><strong>{{ $money($item->amount) }}</strong></div>
                        @empty
                            <div><span>No company-only cost</span><strong>{{ $money(0) }}</strong></div>
                        @endforelse
                    </div>
                </div>
                <div class="tree-node tree-node-net">
                    <strong>Net Salary</strong>
                    <span>{{ $latestPayroll ? $money($latestPayroll->net_pay) : 'Calculate payroll first' }}</span>
                </div>
            </div>
        </div>
    </div>

    @if (config('payroll.payroll_rules.bonus.enabled'))
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">Bonus / Gratuity Bucket</h5></div>
            <div class="card-body">
                <div class="employee-bucket-row"><span>Financial Year</span><strong>{{ $bonusPlan['financial_year'] }}</strong></div>
                <div class="employee-bucket-row"><span>Annual basic</span><strong>{{ $money($bonusPlan['annual_basic']) }}</strong></div>
                <div class="employee-bucket-row"><span>Yearly provision 15%</span><strong>{{ $money($bonusPlan['annual_provision']) }}</strong></div>
                <div class="employee-bucket-row"><span>Monthly provision</span><strong>{{ $money($bonusPlan['monthly_provision']) }}</strong></div>
                <div class="employee-bucket-row"><span>Raksha Bandhan release 3%</span><strong>{{ $money($bonusPlan['raksha_bandhan']) }}</strong></div>
                <div class="employee-bucket-row"><span>Diwali release 2%</span><strong>{{ $money($bonusPlan['diwali']) }}</strong></div>
                <div class="employee-bucket-row employee-bucket-total"><span>Balance bucket</span><strong>{{ $money($bonusPlan['balance']) }}</strong></div>
            </div>
        </div>
    </div>
    @endif
</div>

<div class="row g-4 mt-1">
    <div class="col-12">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Salary Master History</h5></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Effective Period</th><th>Gross</th><th>Basic</th><th>DA</th><th>Other</th><th>Loan</th><th>Other Expense</th><th>PF</th><th>ESIC</th><th>TDS</th></tr></thead>
                    <tbody>
                        @forelse($salaryHistories as $history)
                            <tr>
                                <td>{{ optional($history->effective_from)->format('d M Y') }} - {{ $history->effective_to ? $history->effective_to->format('d M Y') : 'Current' }}</td>
                                <td>{{ $money($history->gross_monthly) }}</td>
                                <td>{{ $money($history->basic_monthly) }}</td>
                                <td>{{ $money($history->da_monthly) }}</td>
                                <td>{{ $money($history->reportParts()['other']) }}</td>
                                <td>{{ $money($history->loan_amount_monthly) }}</td>
                                <td>{{ $money($history->other_expense_monthly) }}</td>
                                <td>{{ $history->pf_applicable ? 'Yes' : 'No' }}</td>
                                <td>{{ $history->esic_applicable ? 'Yes' : 'No' }}</td>
                                <td>{{ $history->income_tax_applicable ? 'Yes' : 'No' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted">No salary master history yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">Payroll History</h5></div>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th>Month</th><th>Gross/CTC</th><th>Deduction</th><th>Account Credit</th><th>Status</th><th>Payslip</th></tr></thead>
                    <tbody>
                        @forelse($payrolls as $payroll)
                            <tr>
                                <td>{{ optional(optional($payroll->run)->period)->period_key }}</td>
                                <td>{{ $money($payroll->earnedGross()) }}</td>
                                <td>{{ $money($payroll->realDeductions()) }}</td>
                                <td><strong>{{ $money($payroll->net_pay) }}</strong></td>
                                <td><span class="badge bg-label-success">{{ \App\Support\PayrollConstants::payrollStatusLabel($payroll->status) }}</span></td>
                                <td>
                                    @if($payroll->status === \App\Support\PayrollConstants::PAYROLL_PAID)
                                        <button type="button" class="btn btn-sm btn-icon" data-bs-toggle="modal" data-bs-target="#employeeHistoryPayslip{{ $payroll->id }}" title="View payslip">
                                            <i class="ti ti-eye text-primary"></i>
                                        </button>
                                        <a href="{{ route('payroll.employees.payslip.download', $payroll) }}" class="btn btn-sm btn-icon" title="Download payslip">
                                            <i class="ti ti-download text-success"></i>
                                        </a>
                                    @else
                                        <span class="badge bg-label-warning">After release</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">No salary history yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">Leave Category Ledger</h5></div>
            <div class="card-body">
                @foreach($leaveBalances as $balance)
                    <div class="employee-bucket-row">
                        <span>{{ $balance['type']->name }} <small class="text-muted">({{ $balance['type']->is_paid ? 'Paid' : 'Unpaid' }})</small></span>
                        <strong>{{ $balance['remaining'] === null ? 'No balance' : \App\Support\Money::format($balance['remaining']) . ' left' }}</strong>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

@foreach($payrolls as $payroll)
    @if($payroll->status === \App\Support\PayrollConstants::PAYROLL_PAID)
        @component('shared.modal-shell', ['modalId' => 'employeeHistoryPayslip' . $payroll->id, 'dialogClass' => 'modal-xl modal-simple modal-dialog-centered'])
            @include('payroll.partials.payslip', ['payrollEmployee' => $payroll])
        @endcomponent
    @endif
@endforeach

<div class="card mt-4">
    <div class="card-header"><h5 class="mb-0">Month Attendance Detail</h5></div>
    <div class="employee-month-scroll">
        <table class="table table-sm employee-history-attendance mb-0">
            <thead><tr>@foreach($attendanceDays as $day)<th class="text-center">{{ \Carbon\Carbon::parse($day['date'])->format('d') }}<br><small>{{ $day['day'] }}</small></th>@endforeach</tr></thead>
            <tbody><tr>
                @foreach($attendanceDays as $day)
                    @php
                        $class = [
                            'present' => 'success',
                            'leave' => 'info',
                            'absent' => 'danger',
                            'weekly_off' => 'secondary',
                            'holiday' => 'primary',
                            'not_joined' => 'secondary',
                        ][$day['status']] ?? 'secondary';
                    @endphp
                    <td class="text-center">
                        <span class="badge bg-label-{{ $class }}">{{ $day['short'] ?: '-' }}</span>
                        <div class="small text-muted mt-1">{{ $day['label'] }}</div>
                    </td>
                @endforeach
            </tr></tbody>
        </table>
    </div>
</div>
