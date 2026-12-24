<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Leaves Management /</span> {{ $activeTab === 'apply' ? 'Apply Leave' : 'Applied Leaves' }} @include('shared.page-help', ['key' => 'leaves'])</h4>
        <p class="text-muted mb-0">Admin can apply leave for employees, approve it, and attendance will show leave days automatically.</p>
    </div>
    <div class="btn-group leave-tab-actions">
        <a href="{{ route('leaves.apply') }}" data-ajax-link class="btn {{ $activeTab === 'apply' ? 'btn-primary' : 'btn-label-primary' }}">
            <i class="ti ti-send me-1"></i> Request for Leave
        </a>
        <a href="{{ route('leaves.applied') }}" data-ajax-link class="btn {{ $activeTab === 'applied' ? 'btn-primary' : 'btn-label-primary' }}">
            <i class="ti ti-list-check me-1"></i> Applied Leaves
        </a>
        <a href="{{ route('leaves.extra') }}" data-ajax-link class="btn btn-label-primary">
            <i class="ti ti-gift me-1"></i> Extra Leave{{ $compOffEnabled ? ' / Comp Off' : '' }}
        </a>
    </div>
</div>

@if($activeTab === 'apply')
    <div class="card leave-apply-card mb-4">
        <div class="card-body">
            <form method="POST" action="{{ route('leaves.requests.store') }}" data-ajax-form class="leave-sentence-form">
                @csrf
                <input type="hidden" name="status" value="{{ \App\Support\PayrollConstants::LEAVE_PENDING }}">
                <input type="hidden" name="message_subject" value="Leave Application">
                <div class="leave-sentence">
                    <span>I want to apply leave for</span>
                    <select name="employee_id" class="form-select js-common-select leave-inline-control" required {{ \App\Support\EmployeePicker::attributes() }}>
                        <option value="">Employee</option>
                        @foreach($employees as $employeeId => $employeeName)
                            <option value="{{ $employeeId }}">{{ $employeeName }}</option>
                        @endforeach
                    </select>
                    <span>because</span>
                    <select name="reason" class="form-select leave-inline-control leave-reason-select" required>
                        <option value="Medical emergency">There is Medical emergency</option>
                        <option value="I am unwell">I am unwell</option>
                        <option value="Personal work">I have some personal work</option>
                        <option value="Out of station">I am out of station</option>
                        <option value="General emergency">There is General emergency</option>
                        <option value="Other">Others</option>
                    </select>
                    <span>for</span>
                    <select name="leave_type_id" class="form-select js-common-select leave-inline-control" required>
                        <option value="">Leave Type</option>
                        @foreach($leaveTypeOptions as $leaveTypeId => $leaveTypeName)
                            <option value="{{ $leaveTypeId }}">{{ $leaveTypeName }}</option>
                        @endforeach
                    </select>
                    <span>from</span>
                    <input type="date" name="start_date" class="form-control leave-inline-control" required>
                    <span>to</span>
                    <input type="date" name="end_date" class="form-control leave-inline-control" required>
                </div>

                <label class="form-label mt-4">Details for requested leave</label>
                <textarea name="message_body" rows="5" class="form-control leave-apply-message" placeholder="Write any extra details for HR or manager.">Please approve this leave request after checking balance and attendance.</textarea>

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-send me-1"></i> Apply Leave
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="mb-0">Leave Types</h5></div>
        <div class="card-body pt-0">
            <div class="row g-3">
                @foreach($leaveTypes as $leaveType)
                    <div class="col-md-4">
                        <div class="leave-type-tile">
                            <div class="d-flex justify-content-between gap-2">
                                <div>
                                    <h6 class="mb-1">{{ $leaveType->name }}</h6>
                                    <div class="text-muted">{{ $leaveType->code }}</div>
                                </div>
                                <span class="badge bg-label-{{ $leaveType->is_paid ? 'success' : 'danger' }}">{{ $leaveType->is_paid ? 'Paid' : 'Unpaid' }}</span>
                            </div>
                            <div class="mt-3 text-muted">Annual quota: {{ \App\Support\Money::format((float) $leaveType->annual_quota) }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@else
    @include('shared.server-table', ['table' => $leaveRequestsTable])

    <div class="mt-4">
        @include('shared.server-table', ['table' => $leaveTypesTable])
    </div>
@endif

@include('shared.form-modal', [
    'modalId' => $typeTableConfig['modal_id'],
    'title' => 'Add Leave Type',
    'storeAction' => route('leaves.types.store'),
    'fields' => $typeFormFields,
])

@include('shared.form-modal', [
    'modalId' => $requestTableConfig['modal_id'],
    'title' => 'Add Leave',
    'storeAction' => route('leaves.requests.store'),
    'fields' => $requestFormFields,
    'selectOptions' => ['employees' => $employees, 'leave_types' => $leaveTypeOptions],
])
