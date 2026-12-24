@php
    $days = function ($value) {
        return rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    };
    $canManage = $can('leaves.manage');
    // Comp Off shows only when switched on in Settings.
    $compOff = $compOffEnabled;
@endphp
<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Leaves Management /</span> Extra Leave{{ $compOff ? ' / Comp Off' : '' }} @include('shared.page-help', ['key' => 'leave_extra'])</h4>
        <p class="text-muted mb-0">Unused EL moves into next year by itself (shown as "From last year"). Give a specific employee extra EL, CL or ML days for a year{{ $compOff ? ', or Comp Off days when they worked on a Sunday / holiday' : '' }}. A minus number takes days back. The balance updates everywhere (attendance, quick attendance, salary).</p>
    </div>
    <div class="btn-group leave-tab-actions">
        <a href="{{ route('leaves.apply') }}" data-ajax-link class="btn btn-label-primary">
            <i class="ti ti-send me-1"></i> Request for Leave
        </a>
        <a href="{{ route('leaves.applied') }}" data-ajax-link class="btn btn-label-primary">
            <i class="ti ti-list-check me-1"></i> Applied Leaves
        </a>
        <a href="{{ route('leaves.extra') }}" data-ajax-link class="btn btn-primary">
            <i class="ti ti-gift me-1"></i> Extra Leave{{ $compOff ? ' / Comp Off' : '' }}
        </a>
    </div>
</div>

<div class="row g-4">
    @if($canManage)
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><h5 class="mb-0">Give extra leave</h5></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('leaves.extra.store') }}" data-ajax-form class="row g-3">
                        @csrf
                        <div class="col-12">
                            <label class="form-label" for="extraEmployee">Employee</label>
                            <select id="extraEmployee" name="employee_id" class="form-select js-common-select" required {{ \App\Support\EmployeePicker::attributes() }}>
                                <option value="">Select employee</option>
                                @foreach($employees as $id => $label)
                                    <option value="{{ $id }}" {{ optional($employee)->id === (int) $id ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label d-block">Leave</label>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach($leaveTypes as $type)
                                    <input type="radio" class="btn-check" name="leave_type_id" id="extraType{{ $type->id }}" value="{{ $type->id }}" {{ $loop->first ? 'checked' : '' }}>
                                    <label class="btn btn-sm btn-outline-primary" for="extraType{{ $type->id }}">{{ $type->code }} · {{ $type->name }}</label>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="extraDays">Days</label>
                            <input type="number" id="extraDays" name="days" class="form-control" step="0.5" min="-365" max="365" value="1" required>
                            <div class="form-text">Use −1 to take a day back.</div>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="extraYear">For year</label>
                            <input type="number" id="extraYear" name="year" class="form-control" min="2000" max="2100" value="{{ $year }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="extraReason">Reason <span class="text-danger">*</span></label>
                            <input type="text" id="extraReason" name="reason" class="form-control" maxlength="200" required placeholder="e.g. Worked on Sunday 14 Sep, stock audit">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary"><i class="ti ti-plus me-1"></i> Give leave</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <div class="{{ $canManage ? 'col-lg-7' : 'col-12' }}">
        <div class="card h-100">
            <div class="card-header">
                <form method="GET" action="{{ route('leaves.extra') }}" class="row g-2 align-items-end filter-bar">
                    <div class="col-md-7">
                        <label class="form-label small mb-1" for="balanceEmployee">Leave balance of</label>
                        <select id="balanceEmployee" name="employee" class="form-select form-select-sm js-common-select" {{ \App\Support\EmployeePicker::attributes() }}>
                            <option value="">Select employee</option>
                            @foreach($employees as $id => $label)
                                <option value="{{ $id }}" {{ optional($employee)->id === (int) $id ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="balanceYear">Year</label>
                        <input type="number" id="balanceYear" name="year" class="form-control form-control-sm" min="2000" max="2100" value="{{ $year }}">
                    </div>
                    <div class="col-6 col-md-2">
                        <button type="submit" class="btn btn-sm btn-primary w-100">Show</button>
                    </div>
                </form>
            </div>
            <div class="card-body">
                @if($employee)
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Leave</th>
                                    <th class="text-end">Yearly quota</th>
                                    <th class="text-end" title="Unused days of {{ $year - 1 }} moved into {{ $year }}">From {{ $year - 1 }}</th>
                                    <th class="text-end">Extra given</th>
                                    <th class="text-end">Total</th>
                                    <th class="text-end">Used</th>
                                    <th class="text-end">Left</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($balances as $balance)
                                    <tr>
                                        <td><span class="fw-medium">{{ $balance['type']->code }}</span> <span class="text-muted small">{{ $balance['type']->name }}</span></td>
                                        <td class="text-end">{{ $days($balance['base']) }}</td>
                                        <td class="text-end {{ $balance['carried'] > 0 ? 'text-info fw-medium' : 'text-muted' }}">{{ $balance['carried'] > 0 ? '+' . $days($balance['carried']) : '-' }}</td>
                                        <td class="text-end {{ $balance['extra'] > 0 ? 'text-success fw-medium' : ($balance['extra'] < 0 ? 'text-danger fw-medium' : 'text-muted') }}">{{ $balance['extra'] > 0 ? '+' : '' }}{{ $days($balance['extra']) }}</td>
                                        <td class="text-end">{{ $days($balance['quota']) }}</td>
                                        <td class="text-end">{{ $days($balance['used']) }}</td>
                                        <td class="text-end fw-semibold">{{ $days($balance['remaining']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-muted mb-0">Pick an employee to see their EL, CL, ML{{ $compOff ? ' and Comp Off' : '' }} balance for {{ $year }}.</p>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card" id="extraGrants" data-ajax-region>
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0">Extra leave given in {{ $year }}{{ $employee ? ' to ' . $employee->name : '' }}</h5>
                @if($employee)
                    <a href="{{ route('leaves.extra', ['year' => $year]) }}" class="btn btn-sm btn-label-secondary" data-ajax-link><i class="ti ti-filter-off me-1"></i> All employees</a>
                @endif
            </div>
            <div class="table-responsive table-fixed-height">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Given on</th>
                            <th>Employee</th>
                            <th>Leave</th>
                            <th class="text-end">Days</th>
                            <th>Reason</th>
                            <th>Given by</th>
                            @if($canManage)<th class="text-end">Remove</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($grants as $grant)
                            <tr>
                                <td class="text-nowrap">{{ optional($grant->granted_on)->format('d M Y') }}</td>
                                <td>{{ optional($grant->employee)->employee_code }} - {{ optional($grant->employee)->name }}</td>
                                <td><span class="badge bg-label-primary">{{ optional($grant->leaveType)->code }}</span></td>
                                <td class="text-end fw-medium {{ $grant->days > 0 ? 'text-success' : 'text-danger' }}">{{ $grant->days > 0 ? '+' : '' }}{{ $days($grant->days) }}</td>
                                <td>{{ $grant->reason ?: '-' }}</td>
                                <td class="text-muted">{{ optional($grant->creator)->name ?: '-' }}</td>
                                @if($canManage)
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('leaves.extra.destroy', $grant) }}" data-ajax-form data-confirm-title="{{ __('messages.confirm_titles.remove_extra_leave') }}" data-confirm-irreversible data-confirm="{{ __('messages.confirm.remove_extra_leave', ['leave' => optional($grant->leaveType)->code, 'days' => $days($grant->days)]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-icon btn-label-danger" title="Remove"><i class="ti ti-trash"></i></button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No extra leave given in {{ $year }} yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2" data-ajax-pages="#extraGrants">
                <form method="GET" action="{{ route('leaves.extra') }}" data-ajax-get data-ajax-target="#extraGrants" class="d-flex align-items-center gap-2">
                    <input type="hidden" name="year" value="{{ $year }}">
                    @if($employee)<input type="hidden" name="employee" value="{{ $employee->id }}">@endif
                    <select name="per_page" class="form-select form-select-sm w-auto" aria-label="Rows per page">
                        @foreach(\App\Support\PerPage::OPTIONS as $size)
                            <option value="{{ $size }}" {{ $perPage === $size ? 'selected' : '' }}>{{ $size }} rows</option>
                        @endforeach
                    </select>
                    <small class="text-muted">{{ $grants->total() }} in all</small>
                </form>
                {{ $grants->links() }}
            </div>
        </div>
    </div>
</div>
