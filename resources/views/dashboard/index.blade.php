@php
    use App\Support\Money;

    $a = $analytics;
    $quick = function (string $key) {
        return route('payroll-reports.index', ['quick' => $key]);
    };
    // Only the charts shown on the dashboard.
    $chartData = [
        'trend' => $a['trend'],
        'status' => $a['status'],
        'departments' => $a['departments'],
        'attendance' => $a['attendance'],
    ];
@endphp

<div class="dashboard" data-dashboard>
    <script type="application/json" id="dashboardData">@json($chartData)</script>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h4 class="mb-1">Payroll Dashboard @include('shared.page-help', ['key' => 'dashboard'])</h4>
            <p class="text-muted mb-0">Salary month <strong>{{ $a['month_label'] }}</strong>. Click a chart or list to open its full report.</p>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <form method="GET" action="{{ route('dashboard') }}" class="d-flex gap-2 align-items-center">
                <input type="month" name="month" value="{{ $salaryMonth }}" max="{{ now()->format('Y-m') }}" class="form-control form-control-sm" aria-label="Salary month" onchange="this.form.submit()">
            </form>
            <a href="{{ route('payroll.index', ['month' => $salaryMonth]) }}" class="btn btn-sm btn-primary" data-ajax-link>
                <i class="ti ti-calculator me-1"></i> Salary Register
            </a>
            <a href="{{ route('payroll-reports.index') }}" class="btn btn-sm btn-label-primary" data-ajax-link>
                <i class="ti ti-report-analytics me-1"></i> Reports
            </a>
        </div>
    </div>

    {{-- Charts --}}
    <div class="row g-4 mb-4">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-start">
                    <div>
                        <h5 class="mb-0">Salary trend — month by month</h5>
                        <small class="text-muted">Net pay, deductions and company cost each month</small>
                    </div>
                    <a href="{{ $quick('monthly_trend') }}" data-ajax-link class="btn btn-sm btn-label-secondary">View report</a>
                </div>
                <div class="card-body"><div class="dashboard-chart" data-chart="trend"></div></div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-start">
                    <div>
                        <h5 class="mb-0">Salary status</h5>
                        <small class="text-muted">{{ $a['month_label'] }}</small>
                    </div>
                    <a href="{{ route('payroll.index', ['month' => $salaryMonth]) }}" data-ajax-link class="btn btn-sm btn-label-secondary">Open</a>
                </div>
                <div class="card-body"><div class="dashboard-chart" data-chart="status"></div></div>
            </div>
        </div>

        <div class="col-xl-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-start">
                    <div>
                        <h5 class="mb-0">Department-wise salary cost</h5>
                        <small class="text-muted">Net pay and deductions — {{ $a['month_label'] }}</small>
                    </div>
                    <a href="{{ $quick('department_cost') }}" data-ajax-link class="btn btn-sm btn-label-secondary">View report</a>
                </div>
                <div class="card-body"><div class="dashboard-chart" data-chart="departments"></div></div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-start">
                    <div>
                        <h5 class="mb-0">Attendance</h5>
                        <small class="text-muted">Working days, {{ $a['month_label'] }}</small>
                    </div>
                    <a href="{{ $quick('attendance_month') }}" data-ajax-link class="btn btn-sm btn-label-secondary">View report</a>
                </div>
                <div class="card-body"><div class="dashboard-chart" data-chart="attendance"></div></div>
            </div>
        </div>
    </div>
    {{-- Lists --}}
    <div class="row g-4 mb-4">
        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Loss of pay — {{ $a['month_label'] }}</h6>
                    <a href="{{ $quick('loss_of_pay') }}" data-ajax-link class="small">All</a>
                </div>
                <ul class="list-group list-group-flush dashboard-list">
                    @forelse($a['lop'] as $item)
                        <li class="list-group-item d-flex justify-content-between gap-2">
                            <div><div class="fw-medium">{{ $item['name'] }}</div><small class="text-muted">{{ $item['department'] ?: '-' }}</small></div>
                            <span class="badge bg-label-danger align-self-center">{{ rtrim(rtrim(number_format($item['days'], 1), '0'), '.') }} days</span>
                        </li>
                    @empty
                        <li class="list-group-item text-muted small">No salary cut for absence.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Recent increments</h6>
                    <a href="{{ $quick('increments') }}" data-ajax-link class="small">All</a>
                </div>
                <ul class="list-group list-group-flush dashboard-list">
                    @forelse($a['increments'] as $item)
                        <li class="list-group-item d-flex justify-content-between gap-2">
                            <div><div class="fw-medium">{{ $item['name'] }}</div><small class="text-muted">{{ $item['date'] }}</small></div>
                            <div class="text-end align-self-center">
                                <div class="text-success fw-medium">+{{ Money::format($item['amount'], 0) }}</div>
                                @if($item['percent'] !== null)<small class="text-muted">{{ $item['percent'] }}%</small>@endif
                            </div>
                        </li>
                    @empty
                        <li class="list-group-item text-muted small">No increment in the last 12 months.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Leave waiting for approval</h6>
                    <a href="{{ route('leaves.applied') }}" data-ajax-link class="small">All</a>
                </div>
                <ul class="list-group list-group-flush dashboard-list">
                    @forelse($a['pending_leaves'] as $item)
                        <li class="list-group-item d-flex justify-content-between gap-2">
                            <div><div class="fw-medium">{{ $item['name'] }}</div><small class="text-muted">{{ $item['type'] }} · {{ $item['dates'] }}</small></div>
                            <span class="badge bg-label-warning align-self-center">{{ rtrim(rtrim(number_format($item['days'], 1), '0'), '.') }} d</span>
                        </li>
                    @empty
                        <li class="list-group-item text-muted small">Nothing waiting. All leaves are decided.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-md-6 col-xl-3">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">On leave today</h6>
                    <a href="{{ route('leaves.applied') }}" data-ajax-link class="small">All</a>
                </div>
                <ul class="list-group list-group-flush dashboard-list">
                    @forelse($todayLeaves as $leaveRequest)
                        <li class="list-group-item d-flex justify-content-between gap-2">
                            <div><div class="fw-medium">{{ optional($leaveRequest->employee)->name }}</div><small class="text-muted">{{ optional($leaveRequest->leaveType)->name }}</small></div>
                            <span class="badge bg-label-{{ $leaveRequest->status === \App\Support\PayrollConstants::LEAVE_APPROVED ? 'success' : 'warning' }} align-self-center">{{ \App\Support\PayrollConstants::leaveStatusLabel($leaveRequest->status) }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-muted small">Everyone is in today.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
