<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Attendance /</span> Monthly Sheet @include('shared.page-help', ['key' => 'attendance'])</h4>
        <p class="text-muted mb-0">Click a box to change it: <strong>–</strong> not marked → <strong>P</strong> present → <strong>A</strong> absent → <strong>L</strong> leave. Sundays (WO) and holidays (HD) are filled automatically. Press <strong>Save Attendance</strong> when done.</p>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        @include('attendance.partials.revert-month', ['back' => 'sheet'])
        <a href="{{ route('attendance.quick', ['month' => $selectedMonth]) }}" class="btn btn-label-primary text-nowrap" data-ajax-link title="Fill only totals (present, leave, absent) for all employees"><i class="ti ti-bolt me-1"></i> Quick Attendance</a>
        <form method="GET" action="{{ route('attendance.index') }}" class="d-flex gap-2 align-items-center filter-bar">
            <input type="month" name="month" value="{{ $selectedMonth }}" class="form-control" aria-label="Month">
            <button type="submit" class="btn btn-primary text-nowrap">
                <i class="ti ti-calendar-search me-1"></i> View
            </button>
        </form>
    </div>
</div>

<div class="card attendance-bulk-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-1">Attendance Sheet</h5>
            <div class="text-muted">{{ \Carbon\Carbon::createFromFormat('Y-m', $selectedMonth)->format('F Y') }}</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-label-success js-attendance-fill-present" title="Only blank (–) days become Present; days you already marked stay as they are">
                <i class="ti ti-checks me-1"></i> Fill Blank as Present
            </button>
            <button type="button" class="btn btn-label-secondary js-attendance-all-present">
                <i class="ti ti-check me-1"></i> All Present
            </button>
            <button type="button" class="btn btn-label-danger js-attendance-all-absent">
                <i class="ti ti-x me-1"></i> Mark All Absent
            </button>
            <button type="button" class="btn btn-label-warning js-attendance-all-leave">
                <i class="ti ti-beach me-1"></i> Mark All Leave
            </button>
            <button type="submit" form="monthlyAttendanceForm" class="btn btn-primary">
                <i class="ti ti-device-floppy me-1"></i> Save Attendance
            </button>
        </div>
    </div>

    <div class="px-4 pb-3 d-flex flex-wrap justify-content-between align-items-end gap-3 filter-bar" data-attendance-filters>
        <div class="d-flex flex-wrap gap-2 align-items-end">
            <div>
                <label class="form-label small mb-1" for="attendanceSearch">Search</label>
                <input type="search" id="attendanceSearch" class="form-control form-control-sm" placeholder="Name or code" data-att-search autocomplete="off">
            </div>
            <div>
                <label class="form-label small mb-1" for="attendanceDepartment">Department</label>
                <select id="attendanceDepartment" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All departments" data-att-department>
                    @foreach($sheetEmployees->pluck('department.name')->filter()->unique()->sort() as $department)
                        <option value="{{ $department }}">{{ $department }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label small mb-1" for="attendanceCategory">Employee Category</label>
                <select id="attendanceCategory" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All categories" data-att-category>
                    {{-- Opens with the default category (Office Staff) picked; Clear shows everyone. --}}
                    @php $defaultCategory = $categoryFilterDefault; @endphp
                    @foreach($categoryFilterOptions as $categoryKey => $categoryLabel)
                        <option value="{{ $categoryKey }}" @if((string) $categoryKey === $defaultCategory) selected @endif>{{ $categoryLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label small mb-1" for="attendanceShow">Show</label>
                <select id="attendanceShow" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All employees" data-att-show>
                    <option value="absent">With absent days</option>
                    <option value="leave">With leave days</option>
                    <option value="unmarked">With days not marked</option>
                </select>
            </div>
            <button type="button" class="btn btn-sm btn-label-secondary" data-att-clear disabled title="Clear search and filters"><i class="ti ti-filter-off me-1"></i> Clear</button>
            <div class="small text-muted pb-1" data-att-count></div>
        </div>
        <div class="attendance-legend">
            <span><i class="lg-present"></i> P Present</span>
            <span><i class="lg-absent"></i> A Absent</span>
            <span><i class="lg-leave"></i> L Leave</span>
            <span><i class="lg-weekly"></i> WO Sunday</span>
            <span><i class="lg-holiday"></i> HD Holiday</span>
            <span><i class="lg-unmarked"></i> – Not marked</span>
        </div>
    </div>
    <form id="monthlyAttendanceForm" method="POST" action="{{ route('attendance.bulk') }}" data-ajax-form data-attendance-sheet-form data-no-validate>
        @csrf
        <input type="hidden" name="month" value="{{ $selectedMonth }}">
        {{-- The changed rows go as one JSON field (js/employee-sheet.js): the day boxes have no name. --}}
        <input type="hidden" name="sheet_json" value="" data-sheet-json>
        <div class="attendance-sheet-scroll">
            <table data-sortable class="table table-sm align-middle attendance-month-table mb-0">
                <thead>
                    <tr>
                        <th class="attendance-sticky attendance-employee">Employee</th>
                        <th class="text-center attendance-control-col">Row P</th>
                        @foreach($monthDays as $day)
                            @php $holidayName = $holidayMap->get($day->toDateString()); @endphp
                            <th class="text-center @if($day->isSunday()) attendance-sunday @elseif($holidayName) attendance-holiday @endif @if($day->gt(\Carbon\Carbon::today())) attendance-future @endif" @if($holidayName) title="{{ $holidayName }}" @endif>
                                <div>{{ $day->format('d') }}</div>
                                <small>{{ $day->format('D') }}</small>
                            </th>
                        @endforeach
                        <th class="text-center">Present</th>
                        <th class="text-center">Absent</th>
                        <th class="text-center">Weekly Off</th>
                        <th class="text-center">Holiday</th>
                        <th class="text-center">Leave</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($sheetEmployees as $employee)
                        @php
                            // This employee's holidays: the ones for everyone and their category's.
                            $rowHolidays = $employeeHolidays->get($employee->id, collect());
                            $presentCount = 0;
                            $absentCount = 0;
                            $weeklyOffCount = 0;
                            $holidayCount = 0;
                            $leaveCount = 0;
                            // Salary of this month transferred: attendance is final, shown read-only.
                            $isLocked = in_array($employee->id, $lockedEmployeeIds ?? [], true);
                        @endphp
                        <tr data-employee-row data-leave-balance='@json((object) ($leaveBalances[$employee->id] ?? []))' @if($isLocked) data-locked class="attendance-locked-row" @endif data-search="{{ strtolower($employee->employee_code . ' ' . $employee->name) }}" data-department="{{ optional($employee->department)->name }}" data-category="{{ $employee->filter_category_key }}">
                            <td class="attendance-sticky attendance-employee">
                                <span class="text-muted me-1" data-serial data-serial-dot></span><a href="{{ route('employees.history', $employee) }}" data-ajax-link class="fw-medium">{{ $employee->name }}</a>
                                <div class="text-muted">{{ $employee->employee_code }}@if($employee->department) · {{ $employee->department->name }}@endif</div>
                                @if(! $isLocked && in_array($employee->id, $transferredEmployeeIds ?? [], true))
                                    <span class="badge bg-label-info mt-1" title="{{ __('messages.attendance.transferred_badge') }}"><i class="ti ti-arrows-exchange me-1"></i>Salary transferred</span>
                                @endif
                                @if($isLocked)
                                    <span class="badge bg-label-secondary mt-1" title="{{ __('messages.attendance.locked', ['name' => $employee->name, 'months' => \Carbon\Carbon::createFromFormat('Y-m', $selectedMonth)->format('M Y')]) }}"><i class="ti ti-lock me-1"></i>{{ __('messages.attendance.locked_badge') }}</span>
                                @endif
                            </td>
                            <td class="text-center attendance-control-col">
                                @if($isLocked)
                                    <i class="ti ti-lock text-muted" title="{{ __('messages.attendance.locked_badge') }}"></i>
                                @else
                                    <button type="button" class="btn btn-xs btn-label-success js-attendance-row-present">All P</button>
                                @endif
                            </td>
                            @foreach($monthDays as $day)
                                @php
                                    $dateKey = $day->toDateString();
                                    $isFuture = $day->gt(\Carbon\Carbon::today());
                                    $isBeforeJoining = $employee->joining_date && $day->lt($employee->joining_date->copy()->startOfDay());
                                    $isWeeklyOff = \App\Support\WeeklyOff::isOff($employee, $day);
                                    $entry = $attendanceMap->get($employee->id . '_' . $dateKey);
                                    $holidayName = $rowHolidays->get($dateKey);
                                    $leaveRequest = $leaveMap->get($employee->id . '_' . $dateKey);
                                    $leaveTitle = $leaveRequest
                                        ? trim((optional($leaveRequest->leaveType)->name ?: 'Leave') . ' - ' . \App\Support\PayrollConstants::leaveStatusLabel($leaveRequest->status) . ($leaveRequest->reason ? ' - ' . $leaveRequest->reason : ''))
                                        : null;
                                    if ($isBeforeJoining) {
                                        $status = 'not_joined';
                                    } elseif ($isFuture) {
                                        $status = 'future';
                                    } elseif ($isWeeklyOff) {
                                        // A weekly off marked absent: that Sunday is not paid.
                                        $status = (int) optional($entry)->status === \App\Support\PayrollConstants::ATTENDANCE_ABSENT ? 'absent' : 'weekly_off';
                                    } elseif ($holidayName) {
                                        $status = 'holiday';
                                    } elseif ((int) optional($entry)->status === \App\Support\PayrollConstants::ATTENDANCE_LEAVE || ($leaveRequest && $leaveRequest->status === \App\Support\PayrollConstants::LEAVE_APPROVED)) {
                                        $status = 'leave';
                                    } else {
                                        $status = \App\Support\PayrollConstants::attendanceKey(optional($entry)->status);
                                    }
                                    // A day nobody has marked stays blank; it must not be saved as absent by accident.
                                    $status = in_array($status, ['present', 'absent', 'weekly_off', 'holiday', 'leave', 'future', 'not_joined'], true) ? $status : 'not_marked';
                                    if ($status === 'present') { $presentCount++; }
                                    // Half-absent day (Quick Attendance): the other half is worked.
                                    $halfAbsent = $status === 'absent' && in_array(optional($entry)->leave_day_part, ['first_half', 'second_half'], true);
                                    if ($status === 'absent') { $absentCount += $halfAbsent ? 0.5 : 1; }
                                    $presentCount += $halfAbsent ? 0.5 : 0;
                                    if ($status === 'weekly_off') { $weeklyOffCount++; }
                                    if ($status === 'holiday') { $holidayCount++; }
                                    if ($status === 'leave') {
                                        $part = optional($entry)->leave_day_part ?: 'full';
                                        $half = in_array($part, ['first_half', 'second_half'], true);
                                        $leaveCount += $half ? 0.5 : 1;
                                        // Half-day leave: the other half is worked (Present 0.5); the leave half is paid too.
                                        $presentCount += $half ? 0.5 : 0;
                                    }
                                @endphp
                                <td class="text-center attendance-cell @if($isWeeklyOff) attendance-sunday @elseif($holidayName) attendance-holiday @endif @if($isFuture || $isBeforeJoining) attendance-future @endif @if($status === 'leave') is-leave-cell @endif" @if($isWeeklyOff) title="Weekly off ({{ \App\Support\WeeklyOff::label($day) }})" @elseif($holidayName) title="{{ $holidayName }}" @elseif($isBeforeJoining) title="Before joining date {{ $employee->joining_date->format('d M Y') }}" @endif>
                                    @if($isLocked)
                                        @php
                                            $lockedMark = ['present' => ['P', 'is-present'], 'absent' => [$halfAbsent ? '½A' : 'A', 'is-absent'], 'leave' => ['L', 'is-leave'], 'weekly_off' => ['WO', 'attendance-mark-weekly'], 'holiday' => ['HD', 'attendance-mark-holiday'], 'not_marked' => ['–', 'is-unmarked']][$status] ?? ['--', 'attendance-mark-future'];
                                        @endphp
                                        <span class="attendance-mark attendance-toggle {{ $lockedMark[1] }} is-locked" title="{{ __('messages.attendance.locked_badge') }}">{{ $lockedMark[0] }}</span>
                                    @elseif($isBeforeJoining)
                                        <span class="attendance-mark attendance-mark-future">--</span>
                                    @elseif($isFuture)
                                        <span class="attendance-mark attendance-mark-future">--</span>
                                    @elseif($isWeeklyOff)
                                        {{-- Click: WO ↔ A (absent on the weekly off = that day is not paid). --}}
                                        <input type="hidden" data-weekly-status data-field="status[{{ $employee->id }}][{{ $dateKey }}]" value="{{ $status === 'absent' ? 'absent' : 'weekly_off' }}">
                                        <button type="button" class="attendance-toggle js-weekly-toggle {{ $status === 'absent' ? 'is-absent' : 'attendance-mark-weekly' }}" title="Weekly off ({{ \App\Support\WeeklyOff::label($day) }}) – click to mark absent (not paid)">{{ $status === 'absent' ? 'A' : 'WO' }}</button>
                                    @elseif($holidayName)
                                        <input type="hidden" data-field="status[{{ $employee->id }}][{{ $dateKey }}]" value="holiday">
                                        <span class="attendance-mark attendance-mark-holiday">HD</span>
                                    @elseif($status === 'leave')
                                        <input type="hidden" data-attendance-status data-field="status[{{ $employee->id }}][{{ $dateKey }}]" value="leave">
                                        <button type="button" class="attendance-toggle js-attendance-toggle is-leave" title="{{ $leaveTitle ?: 'Leave' }}">L</button>
                                        <div class="attendance-leave-controls">
                                            @php
                                                $selectedLeaveType = optional($entry)->leave_type_id ?: optional($leaveRequest)->leave_type_id;
                                                $part = optional($entry)->leave_day_part ?: 'full';
                                            @endphp
                                            <input type="hidden" data-leave-type-hidden data-field="leave_type[{{ $employee->id }}][{{ $dateKey }}]" value="{{ $selectedLeaveType }}">
                                            <input type="hidden" data-leave-part-hidden data-field="leave_part[{{ $employee->id }}][{{ $dateKey }}]" value="{{ $part }}">
                                            <select class="form-select form-select-sm" data-leave-type-select title="Leave type">
                                                <option value="">Auto</option>
                                                @foreach($leaveTypes as $leaveType)
                                                    <option value="{{ $leaveType->id }}" {{ (int) $selectedLeaveType === $leaveType->id ? 'selected' : '' }}>
                                                        {{ $leaveType->code }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            <select class="form-select form-select-sm" data-leave-part-select title="Leave day">
                                                <option value="full" {{ $part === 'full' ? 'selected' : '' }}>Full</option>
                                                <option value="first_half" {{ $part === 'first_half' ? 'selected' : '' }}>1st Half</option>
                                                <option value="second_half" {{ $part === 'second_half' ? 'selected' : '' }}>2nd Half</option>
                                            </select>
                                        </div>
                                    @else
                                        <input type="hidden" data-attendance-status data-field="status[{{ $employee->id }}][{{ $dateKey }}]" value="{{ $status === 'not_marked' ? '' : $status }}">
                                        <button type="button" class="attendance-toggle js-attendance-toggle {{ $status === 'present' ? 'is-present' : ($status === 'absent' ? 'is-absent' : 'is-unmarked') }}" aria-label="Toggle attendance" @if($halfAbsent) data-half-absent @endif title="{{ $leaveRequest ? 'Leave request (' . $leaveTitle . ') — approve it in Leaves to count it as leave' : ($halfAbsent ? 'Half day absent, half present. Change the Absent days on Quick Attendance to make it a whole day. Click to change: P = Present, L = Leave' : 'Click to change: P = Present, A = Absent, L = Leave') }}" @if($leaveRequest) style="outline: 2px dashed var(--att-leave); outline-offset: -2px;" @endif>
                                            {{ $status === 'present' ? 'P' : ($status === 'absent' ? ($halfAbsent ? '½A' : 'A') : '–') }}
                                        </button>
                                        <div class="attendance-leave-controls">
                                            <input type="hidden" data-leave-type-hidden data-field="leave_type[{{ $employee->id }}][{{ $dateKey }}]" value="">
                                            <input type="hidden" data-leave-part-hidden data-field="leave_part[{{ $employee->id }}][{{ $dateKey }}]" value="full">
                                            <select class="form-select form-select-sm" data-leave-type-select title="Leave type">
                                                <option value="">Auto</option>
                                                @foreach($leaveTypes as $leaveType)
                                                    <option value="{{ $leaveType->id }}">{{ $leaveType->code }}</option>
                                                @endforeach
                                            </select>
                                            <select class="form-select form-select-sm" data-leave-part-select title="Leave day">
                                                <option value="full">Full</option>
                                                <option value="first_half">1st Half</option>
                                                <option value="second_half">2nd Half</option>
                                            </select>
                                        </div>
                                    @endif
                                </td>
                            @endforeach
                            <td class="text-center"><span class="badge bg-label-success" data-present-count>{{ $presentCount }}</span></td>
                            <td class="text-center"><span class="badge bg-label-danger" data-absent-count>{{ $absentCount }}</span></td>
                            <td class="text-center"><span class="badge bg-label-secondary" data-weekly-count>{{ $weeklyOffCount }}</span></td>
                            <td class="text-center"><span class="badge bg-label-primary" data-holiday-count>{{ $holidayCount }}</span></td>
                            <td class="text-center"><span class="badge attendance-badge-leave" data-leave-count>{{ $leaveCount }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </form>
</div>
