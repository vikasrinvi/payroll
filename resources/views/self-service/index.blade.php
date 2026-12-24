<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Employee Login /</span> My Attendance</h4>
        <p class="text-muted mb-0">Holiday calendar, approved leaves, and attendance entries are synced into this monthly sheet.</p>
    </div>
    <form method="GET" action="{{ route('self-service.index') }}" class="d-flex gap-2 align-items-center">
        <select name="month" class="form-select" onchange="this.form.submit()">
            @foreach($monthOptions as $monthValue => $monthLabel)
                <option value="{{ $monthValue }}" @if($selectedMonth === $monthValue) selected @endif>{{ $monthLabel }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-primary">
            <i class="ti ti-calendar-search me-1"></i> View
        </button>
    </form>
</div>

@if(! $employee)
    <div class="card">
        <div class="card-body text-center py-5">
            <div class="mb-3">
                <span class="badge bg-label-warning p-3"><i class="ti ti-user-question ti-lg"></i></span>
            </div>
            <h5 class="mb-2">Employee profile not linked</h5>
            <p class="text-muted mb-0">This page shows self-service attendance, leave, and payslip data only after the logged-in user is linked to an employee record.</p>
        </div>
    </div>
@else
<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted mb-1">Working Days</div>
                <h3 class="mb-0">{{ $monthSummary['working_days'] }}</h3>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted mb-1">Paid Leave</div>
                <h3 class="mb-0">{{ number_format((float) $monthSummary['paid_leave_days'], 1) }}</h3>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted mb-1">Absent/Unpaid</div>
                <h3 class="mb-0">{{ number_format((float) $monthSummary['unpaid_days'], 1) }}</h3>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted mb-1">Weekly Off + Holidays</div>
                <h3 class="mb-0">{{ $monthSummary['weekly_off_days'] + $monthSummary['holiday_days'] }}</h3>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-12">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Daily Attendance</h5>
                <span class="badge bg-label-secondary">Only today can be logged</span>
            </div>
            <div class="employee-month-scroll">
                <table class="table table-sm align-middle mb-0 employee-month-sheet">
                    <thead>
                        <tr>
                            <th class="employee-month-sticky">Employee</th>
                            @foreach($attendanceDays as $day)
                                <th class="text-center">
                                    <div class="fw-medium">{{ \Carbon\Carbon::parse($day['date'])->format('d') }}</div>
                                    <small class="text-muted">{{ $day['day'] }}</small>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="employee-month-sticky">
                                <span class="fw-medium">{{ $employee->name }}</span>
                                <div class="text-muted">{{ $employee->employee_code }}</div>
                            </td>
                            @foreach($attendanceDays as $day)
                                @php
                                    $statusClass = [
                                        'present' => 'success',
                                        'absent' => 'danger',
                                        'leave' => 'info',
                                        'weekly_off' => 'secondary',
                                        'holiday' => 'primary',
                                        'not_marked' => 'light',
                                        'future' => 'secondary',
                                    ][$day['status']] ?? 'secondary';
                                    $isToday = $day['date'] === $todayDate;
                                    $canLogToday = $isCurrentMonth && $isToday;
                                @endphp
                                <td class="text-center employee-day-cell @if($isToday) employee-day-today @endif @if($day['status'] === 'future') employee-day-future @endif">
                                    @if($canLogToday)
                                        <button type="button" class="btn btn-sm btn-label-primary employee-day-button" data-bs-toggle="modal" data-bs-target="#todayAttendanceModal">
                                            <span class="badge bg-label-{{ $statusClass }}">{{ $day['short'] ?: 'Log' }}</span>
                                            <span class="employee-day-label">{{ $day['label'] }}</span>
                                            @if($day['in_time'])
                                                <small>{{ $day['in_time'] }} @if($day['out_time']) - {{ $day['out_time'] }} @endif</small>
                                            @else
                                                <small>Click</small>
                                            @endif
                                        </button>
                                    @else
                                        <span class="badge bg-label-{{ $statusClass }}">{{ $day['short'] }}</span>
                                        <span class="employee-day-label">{{ $day['label'] }}</span>
                                        @if($day['in_time'])
                                            <small>{{ $day['in_time'] }} @if($day['out_time']) - {{ $day['out_time'] }} @endif</small>
                                        @endif
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Leave Balance</h5>
            </div>
            <div class="card-body">
                @foreach($leaveBalances as $balance)
                    <div class="d-flex justify-content-between border-bottom py-2">
                        <div>
                            <span class="fw-medium">{{ $balance['type']->name }}</span>
                            <div class="small text-muted">{{ $balance['type']->is_paid ? 'Paid leave' : 'Unpaid leave' }}</div>
                        </div>
                        <div class="text-end">
                            @if($balance['remaining'] === null)
                                <span class="badge bg-label-danger">No balance</span>
                            @else
                                <span class="fw-medium">{{ \App\Support\Money::format($balance['remaining']) }}</span>
                                <div class="small text-muted">of {{ \App\Support\Money::format($balance['quota']) }}</div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1">
    <div class="col-12">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">Payslips</h5></div>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th>Gross</th>
                            <th>Deduction</th>
                            <th>Net</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($payslips as $payslip)
                            @php
                                $leaveDeduction = ($payslip->items->firstWhere('component_name', 'Leave/Attendance Deduction') ?: $payslip->items->firstWhere('component_name', 'Before Joining Days (Not Payable)'));
                                $basis = $leaveDeduction ? ($leaveDeduction->meta ?: []) : [];
                            @endphp
                            <tr>
                                <td>{{ optional(optional($payslip->run)->period)->period_key }}</td>
                                <td>{{ \App\Support\Money::format($payslip->earnedGross()) }}</td>
                                <td>{{ \App\Support\Money::format($payslip->realDeductions()) }}</td>
                                <td><strong>{{ \App\Support\Money::format($payslip->net_pay) }}</strong></td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-icon" data-bs-toggle="modal" data-bs-target="#employeePayslip{{ $payslip->id }}">
                                        <i class="text-primary ti ti-eye"></i>
                                    </button>
                                    <a href="{{ route('payroll.employees.payslip.download', $payslip) }}" class="btn btn-sm btn-icon" title="Download payslip">
                                        <i class="text-success ti ti-download"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">No payslips generated yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@component('shared.modal-shell', ['modalId' => 'todayAttendanceModal', 'dialogClass' => 'modal-sm modal-dialog-centered'])
    <div class="text-center">
        <h4 class="mb-2">Log Today Attendance</h4>
        <p class="text-muted mb-4">{{ \Carbon\Carbon::parse($todayDate)->format('d M Y') }}</p>
        <form method="POST" action="{{ route('self-service.today.store') }}" data-ajax-form>
            @csrf
            <button type="submit" class="btn btn-primary w-100">
                <i class="ti ti-clock-check me-1"></i> Log Current Time
            </button>
        </form>
    </div>
@endcomponent

@foreach($payslips as $payslip)
    @component('shared.modal-shell', ['modalId' => 'employeePayslip' . $payslip->id, 'dialogClass' => 'modal-xl modal-simple modal-dialog-centered'])
        @include('payroll.partials.payslip', ['payrollEmployee' => $payslip])
    @endcomponent
@endforeach
@endif
