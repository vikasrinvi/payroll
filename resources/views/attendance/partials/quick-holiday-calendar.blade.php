{{--
    Quick Holiday Calendar: click dates of the year, name them, save them together (public/js/quick-holiday.js).
    "Holiday For": every Employee Category, or one (a category user's is always their own).
--}}
@permission('attendance.manage')
<div class="modal fade" id="quickHolidayModal" tabindex="-1" aria-labelledby="quickHolidayTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="{{ route('holidays.quick') }}" data-ajax-form data-quick-holiday
              data-calendar-url="{{ route('holidays.calendar') }}" data-year="{{ now()->year }}">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="quickHolidayTitle"><i class="ti ti-calendar-plus me-1"></i> Quick Holiday Calendar</h5>
                    <div class="small text-muted">Click the dates that are holidays, name them, and save them together.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 align-items-end mb-3">
                    @if($hasHolidayCategory ?? false)
                        <div class="col-md-5">
                            <label class="form-label" for="quickHolidayFor">Holiday For</label>
                            <select id="quickHolidayFor" name="categories[]" multiple class="form-select js-common-select" data-quick-holiday-for>
                                @foreach($categoryOptions ?? [] as $id => $label)
                                    <option value="{{ $id }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Leave blank for every category, or pick one or more.</div>
                        </div>
                    @endif
                    <div class="col-md-auto">
                        <label class="form-label d-block">Year</label>
                        <div class="btn-group" role="group" aria-label="Year">
                            <button type="button" class="btn btn-outline-secondary" data-quick-holiday-year="-1" aria-label="Previous year"><i class="ti ti-chevron-left"></i></button>
                            <span class="btn btn-outline-secondary disabled fw-semibold quick-holiday-year" data-quick-holiday-year-label>{{ now()->year }}</span>
                            <button type="button" class="btn btn-outline-secondary" data-quick-holiday-year="1" aria-label="Next year"><i class="ti ti-chevron-right"></i></button>
                        </div>
                    </div>
                    <div class="col-md d-flex flex-wrap gap-3 small quick-holiday-legend">
                        <span><i class="quick-holiday-swatch is-selected"></i> New</span>
                        <span><i class="quick-holiday-swatch is-holiday"></i> Holiday</span>
                        <span><i class="quick-holiday-swatch is-other"></i> Other category's holiday</span>
                        <span><i class="quick-holiday-swatch is-off"></i> Weekly off</span>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-lg-8">
                        <div class="quick-holiday-months" data-quick-holiday-months>
                            <div class="text-muted small p-3">Loading…</div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="quick-holiday-list">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="mb-0">New holidays <span class="badge bg-label-primary" data-quick-holiday-count>0</span></h6>
                                <button type="button" class="btn btn-sm btn-text-secondary" data-quick-holiday-clear>Clear</button>
                            </div>
                            <div data-quick-holiday-rows></div>
                            <div class="text-muted small border rounded p-3 text-center" data-quick-holiday-empty>
                                <i class="ti ti-hand-click d-block fs-4 mb-1"></i>
                                Click a date on the calendar to add a holiday.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" data-quick-holiday-save disabled><i class="ti ti-device-floppy me-1"></i> Save holidays</button>
            </div>
        </form>
    </div>
</div>
@endpermission
