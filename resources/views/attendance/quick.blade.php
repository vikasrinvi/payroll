<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Attendance /</span> Quick Attendance @include('shared.page-help', ['key' => 'quick_attendance'])</h4>
        <p class="text-muted mb-0">Fill only <strong>leave</strong> and <strong>Absent</strong> days; every other working day is <strong>Present</strong> by itself and salary is worked on the month's days (30 / 31). Leave can't go above the balance. Press <strong>Save</strong> to create the day-wise attendance. Days already marked on the sheet keep their dates; only as many days change as the totals changed (the latest days of a type that went down). You can fix the exact dates any time on the <a href="{{ route('attendance.index', ['month' => $selectedMonth]) }}" data-ajax-link>Attendance sheet</a>.</p>
    </div>
    @include('attendance.partials.revert-month', ['back' => 'quick'])
    <form method="GET" action="{{ route('attendance.quick') }}" class="d-flex gap-2 align-items-center filter-bar">
        <input type="month" name="month" value="{{ $selectedMonth }}" class="form-control" aria-label="Month">
        <button type="submit" class="btn btn-primary"><i class="ti ti-calendar-search me-1"></i> View</button>
    </form>
</div>

@if($savingNow ?? false)
    <div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
        <span class="spinner-border spinner-border-sm"></span>
        <span>{{ __('messages.attendance.quick_busy') }}</span>
    </div>
@endif

<div class="card" data-quick-attendance>
    <div class="card-header d-flex flex-wrap justify-content-between align-items-end gap-2">
        <div>
            <h5 class="mb-1">{{ $monthLabel }}</h5>
            <div class="text-muted small mb-2">Sundays and holidays are paid automatically. Absent can go up to the whole month (Sundays and holidays too): 28 absent in a 30-day month pays 2 days. A half day is .5 (1.5 absent). EL above its balance is taken from CL, then ML.@if($can('leaves.manage')) <a href="{{ route('leaves.extra') }}" data-ajax-link>Give extra leave</a>@endif</div>
            <div class="attendance-legend">
                <span><i class="lg-present"></i> Present</span>
                <span><i class="lg-leave"></i> Leave (EL / CL / SL)</span>
                <span><i class="lg-absent"></i> Absent</span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-end filter-bar">
            <div>
                <label class="form-label small mb-1" for="quickSearch">Search</label>
                <input type="search" id="quickSearch" class="form-control form-control-sm" placeholder="Name or code" data-qa-search autocomplete="off">
            </div>
            <div>
                <label class="form-label small mb-1" for="quickDepartment">Department</label>
                <select id="quickDepartment" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All departments" data-qa-department>
                    @foreach($departments as $department)
                        <option value="{{ $department }}">{{ $department }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label small mb-1" for="quickCategory">Employee Category</label>
                <select id="quickCategory" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="All categories" data-qa-category>
                    {{-- Opens with the default category (Office Staff) picked; Clear shows everyone. --}}
                    @php $defaultCategory = $categoryFilterDefault; @endphp
                    @foreach($categories as $categoryKey => $categoryLabel)
                        <option value="{{ $categoryKey }}" @if((string) $categoryKey === $defaultCategory) selected @endif>{{ $categoryLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                {{-- Only to look at: ticked rows are saved whichever of these is picked. --}}
                <label class="form-label small mb-1" for="quickTicked">Selected</label>
                <select id="quickTicked" class="form-select form-select-sm" data-qa-ticked aria-label="Show ticked / unticked employees">
                    <option value="">All</option>
                    <option value="yes">Checked only</option>
                    <option value="no">UnChecked only</option>
                </select>
            </div>
            <button type="button" class="btn btn-sm btn-label-secondary" data-qa-clear disabled title="Clear search and filters"><i class="ti ti-filter-off me-1"></i> Clear</button>
            <button type="submit" form="quickAttendanceForm" class="btn btn-sm btn-primary">
                <i class="ti ti-device-floppy me-1"></i> Save
            </button>
        </div>
    </div>

    <form id="quickAttendanceForm" method="POST" action="{{ route('attendance.quick.save') }}" data-ajax-form data-quick-attendance-form @if($savingNow ?? false) data-saving="1" @endif>
        @csrf
        <input type="hidden" name="month" value="{{ $selectedMonth }}">
        <input type="hidden" name="rows_json" value="" data-qa-json>
        <div class="table-responsive quick-attendance-wrap">
            <table data-sortable class="table table-sm align-middle mb-0 quick-attendance-table">
                <thead>
                    <tr>
                        {{-- Tick = saved with Save (all ticked to start); untick employees whose attendance has not come in. --}}
                        <th class="text-center qa-col-pick" data-no-sort style="width: 2.5rem;">
                            <input type="checkbox" class="form-check-input" data-qa-pick-all checked title="Tick / untick every employee shown" aria-label="Tick every employee shown">
                        </th>
                        <th>Employee</th>
                        @foreach($leaveTypes as $type)
                            <th class="text-center qa-col-leave" title="{{ $type->name }}">{{ $type->code }}<div class="small text-muted fw-normal text-capitalize">{{ $type->name }}</div></th>
                        @endforeach
                        <th class="text-center qa-col-absent">Absent</th>
                        <th class="text-center" title="Days the salary is paid for">Payable Days</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $employee = $row['employee'];
                            $available = count($row['days']['working_dates']);
                            $filled = $row['present'] + $row['absent'] + array_sum($row['leave']);
                            // Absent may also take Sundays / holidays and the days after today (whole month).
                            $offs = count($row['days']['off_dates']) + count($row['days']['future_dates']);
                        @endphp
                        <tr data-qa-row="{{ $employee->id }}"
                            data-days="{{ $available }}"
                            data-offs="{{ $offs }}"
                            data-unfilled="{{ $row['locked'] ? 0 : $available - $filled }}"
                            data-salary-days="{{ $row['days']['salary_days'] }}"
                            data-pre-joining="{{ $row['days']['pre_joining'] }}"
                            data-search="{{ strtolower($employee->employee_code . ' ' . $employee->name . ' ' . $employee->designation) }}"
                            data-department="{{ optional($employee->department)->name }}"
                            data-category="{{ $employee->filter_category_key }}"
                            class="{{ $row['locked'] ? 'table-light' : '' }}">
                            <td class="text-center qa-col-pick">
                                <input type="checkbox" class="form-check-input" data-qa-pick @if($row['locked']) disabled @else checked @endif aria-label="Save attendance of {{ $employee->name }}">
                            </td>
                            <td>
                                <div class="fw-medium"><span class="text-muted me-1" data-serial data-serial-dot></span>{{ $employee->name }}</div>
                                <div class="small text-muted">
                                    {{ $employee->employee_code }} · {{ $employee->designation ?: '-' }} · {{ optional($employee->department)->name ?: '-' }}
                                    @if($row['days']['pre_joining'] > 0)
                                        · joined {{ optional($employee->joining_date)->format('d M') }}
                                    @endif
                                </div>
                                @if(! $row['locked'] && $row['transferred'])
                                    <span class="badge bg-label-info" title="{{ __('messages.attendance.transferred_badge') }}"><i class="ti ti-arrows-exchange me-1"></i>Salary transferred</span>
                                @endif
                                @if($row['locked'])
                                    <span class="badge bg-label-secondary">Salary transferred – locked</span>
                                @endif
                            </td>
                            @foreach($leaveTypes as $type)
                                @php
                                    $balance = $row['balance'][$type->id];
                                    $code = strtoupper((string) $type->code);
                                    // EL stays open: above its balance it takes what is left of CL, then ML.
                                    $isEarned = $code === $earnedLeaveCode;
                                    $coversEarned = in_array($code, $coversEarnedCodes, true);
                                    $limit = $balance;
                                    if ($isEarned) {
                                        foreach ($leaveTypes as $other) {
                                            if (in_array(strtoupper((string) $other->code), $coversEarnedCodes, true)) {
                                                $limit += floor(max(0, $row['balance'][$other->id] - $row['leave'][$other->id]) * 2) / 2;
                                            }
                                        }
                                    }
                                @endphp
                                <td class="text-center">
                                    <input type="number" min="0" max="{{ floor($limit * 2) / 2 }}" step="0.5" class="form-control form-control-sm quick-attendance-input qa-leave" value="{{ $row['leave'][$type->id] ?: '' }}" placeholder="0" data-qa-field="leave" data-leave-id="{{ $type->id }}" data-balance="{{ $balance }}" data-code="{{ $type->code }}" @if($isEarned) data-qa-earned @endif @if($coversEarned) data-qa-covers-earned @endif aria-label="{{ $type->code }} days of {{ $employee->name }}" @if($row['locked'] || ($balance < 0.5 && ! $isEarned)) disabled @endif>
                                    <div class="small text-muted" data-qa-balance>left {{ rtrim(rtrim(number_format(max(0, $balance - $row['leave'][$type->id]), 2), '0'), '.') }}</div>
                                </td>
                            @endforeach
                            <td class="text-center">
                                <input type="number" min="0" max="{{ $available + $offs }}" step="0.5" class="form-control form-control-sm quick-attendance-input qa-absent" value="{{ $row['absent'] ?: '' }}" placeholder="0" data-qa-field="absent" aria-label="Absent days of {{ $employee->name }}" @if($row['locked']) disabled @endif>
                            </td>
                            <td class="text-center fw-semibold" data-qa-payable>{{ max(0, $row['days']['salary_days'] - $row['days']['pre_joining'] - $row['absent']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 4 + $leaveTypes->count() }}" class="text-center text-muted py-5">No working employee in this month.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
</div>
