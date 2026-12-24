{{-- Weekly off: the company's (from the "Weekly off" rules below) and employees who have their own day. --}}
@php
    $days = \App\Support\WeeklyOff::DAYS;
    $canManage = $can('attendance.manage');
@endphp
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h5 class="mb-1">Weekly off</h5>
            <div class="small text-muted">
                Company weekly off:
                @forelse($companyWeeklyOff as $day)
                    <span class="badge bg-label-primary">{{ $days[$day] }}</span>
                @empty
                    <span class="badge bg-label-secondary">None</span>
                @endforelse
                · set by the "Weekly off" rows in the calendar below. Employees listed here are off on their own day instead.
            </div>
        </div>
        @if($canManage)
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#employeeWeeklyOffModal">
                <i class="ti ti-calendar-cog me-1"></i> Set employee weekly off
            </button>
        @endif
    </div>
    <div class="card-body pt-0">
        @forelse($ownWeeklyOff as $day => $people)
            <div class="d-flex flex-wrap align-items-center gap-2 py-2 border-top">
                <span class="fw-medium" style="min-width: 7rem;">{{ $days[$day] }} <span class="text-muted small">({{ $people->count() }})</span></span>
                @foreach($people as $person)
                    <span class="badge bg-label-info d-inline-flex align-items-center gap-1">
                        {{ $person->name }} · {{ $person->employee_code }}
                        @if($canManage)
                            <form method="POST" action="{{ route('holidays.employee-weekly-off') }}" data-ajax-form class="d-inline"
                                  data-confirm="Set {{ $person->name }} back to the company weekly off?">
                                @csrf
                                <input type="hidden" name="employee_ids[]" value="{{ $person->id }}">
                                <input type="hidden" name="weekly_off_day" value="">
                                <button type="submit" class="btn btn-link p-0 text-danger lh-1" title="Back to company weekly off" aria-label="Back to company weekly off for {{ $person->name }}"><i class="ti ti-x ti-xs"></i></button>
                            </form>
                        @endif
                    </span>
                @endforeach
            </div>
        @empty
            <div class="text-muted small border-top pt-3">Everyone follows the company weekly off.</div>
        @endforelse
    </div>
</div>

@if($canManage)
    <div class="modal fade" id="employeeWeeklyOffModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="{{ route('holidays.employee-weekly-off') }}" data-ajax-form>
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Set employee weekly off</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body row g-3">
                        <div class="col-12">
                            <label class="form-label" for="weeklyOffEmployees">Employees <span class="text-danger">*</span></label>
                            <select id="weeklyOffEmployees" name="employee_ids[]" class="form-select js-multi-filter" multiple required data-placeholder="Pick one or more employees" {{ \App\Support\EmployeePicker::attributes() }}>
                                @foreach($weeklyOffEmployees as $person)
                                    <option value="{{ $person->id }}">{{ $person->name }} ({{ $person->employee_code }}){{ $person->weekly_off_day !== null ? ' – now ' . $days[$person->weekly_off_day] : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="weeklyOffDay">Weekly off</label>
                            <select id="weeklyOffDay" name="weekly_off_day" class="form-select">
                                @foreach(\App\Support\WeeklyOff::options() as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Same as the "Weekly Off" field in Employees. Saved "WO" days that become working days are cleared (transferred months stay as they are).</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
