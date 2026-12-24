@php
    // Tick boxes for Delete ticked (Employees page), only with the delete permission.
    $canBulkDelete = $can('employees.delete');
@endphp
@foreach($rows as $employee)
    @php
        $statusClass = [
            \App\Support\PayrollConstants::EMPLOYEE_ACTIVE => 'success',
            \App\Support\PayrollConstants::EMPLOYEE_PROBATION => 'info',
            \App\Support\PayrollConstants::EMPLOYEE_ON_NOTICE => 'warning',
            \App\Support\PayrollConstants::EMPLOYEE_SEPARATED => 'secondary',
        ][$employee->status] ?? 'secondary';

        $record = $employee->formRecord();
        $loginUser = $employee->user;
        $loginRole = $loginUser ? $loginUser->roles->first() : null;
    @endphp
    <tr>
        @if($canBulkDelete)
            <td class="server-table-select"><input type="checkbox" class="form-check-input" value="{{ $employee->id }}" data-st-row-select aria-label="Tick {{ $employee->name }}"></td>
        @endif
        {{-- 1, 2, 3… in the list's order (sequence number first), counted on from the earlier pages. --}}
        <td class="fw-medium">{{ ($firstSerial ?? 1) + $loop->index }}</td>
        <td>
            <div class="d-flex justify-content-start align-items-center user-name">
                <div class="avatar-wrapper">
                    <div class="avatar me-2">
                        <span class="avatar-initial rounded-circle bg-label-primary">{{ strtoupper(substr($employee->name, 0, 1)) }}</span>
                    </div>
                </div>
                <div class="d-flex flex-column">
                    <a href="{{ route('employees.history', $employee) }}" data-ajax-link class="emp_name text-truncate fw-medium">{{ $employee->name }}</a>
                    <small class="emp_post text-truncate text-muted">{{ $employee->employee_code }} · {{ $employee->designation ?: 'No designation' }}</small>
                    @if($employee->uan_number || $employee->pf_member_id)
                        <small class="text-truncate text-muted">
                            @if($employee->uan_number)UAN {{ $employee->uan_number }}@endif
                            @if($employee->uan_number && $employee->pf_member_id) · @endif
                            @if($employee->pf_member_id)PF {{ $employee->pf_member_id }}@endif
                        </small>
                    @endif
                </div>
            </div>
        </td>
        <td>{{ $employee->email ?: '-' }}</td>
        <td data-order="{{ optional($employee->joining_date)->format('Ymd') }}">{{ optional($employee->joining_date)->format('d M Y') }}</td>
        <td>{{ optional($employee->department)->name ?: '-' }}</td>
        <td>
            <span class="badge bg-label-{{ $statusClass }}">{{ \App\Support\PayrollConstants::employeeStatusLabel($employee->status) }}</span>
            @if($employee->status === \App\Support\PayrollConstants::EMPLOYEE_PROBATION && $employee->probation_end_date)
                <div class="small text-muted">till {{ $employee->probation_end_date->format('d M Y') }}</div>
            @elseif($employee->status === \App\Support\PayrollConstants::EMPLOYEE_ON_NOTICE && $employee->notice_date)
                <div class="small text-muted">since {{ $employee->notice_date->format('d M Y') }}</div>
            @elseif($employee->status === \App\Support\PayrollConstants::EMPLOYEE_SEPARATED && $employee->separation_date)
                <div class="small text-muted">on {{ $employee->separation_date->format('d M Y') }}</div>
            @endif
        </td>
        @include('shared.audit-cell', ['record' => $employee])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                <div class="d-inline-block">
                    <a href="javascript:;" class="btn btn-sm btn-icon dropdown-toggle hide-arrow" data-bs-toggle="dropdown">
                        <i class="text-primary ti ti-dots-vertical"></i>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end m-0">
                        <a href="{{ route('employees.history', $employee) }}" data-ajax-link class="dropdown-item">View History</a>
                        <button type="button" class="dropdown-item js-sheet-edit"
                            data-modal-id="{{ $tableConfig['modal_id'] }}"
                            data-title="Edit Employee"
                            data-action="{{ route('employees.update', $employee) }}"
                            data-record="{{ json_encode($record) }}">Edit</button>
                        @if($loginUser)
                            <span class="dropdown-item disabled">Login Active ({{ optional($loginRole)->name ?: 'No Role' }})</span>
                        @elseif(! $employee->email)
                            <span class="dropdown-item disabled">Email Required For Login</span>
                        @else
                            <button type="button" class="dropdown-item js-employee-login"
                                data-action="{{ route('employees.login', $employee) }}"
                                data-name="{{ $employee->name }}"
                                data-email="{{ $employee->email }}"
                                data-group="{{ $employee->login_group }}"
                                data-group-name="{{ $employee->login_group_name }}">
                                Create Login
                            </button>
                        @endif
                        <div class="dropdown-divider"></div>
                        @if($employee->status !== \App\Support\PayrollConstants::EMPLOYEE_SEPARATED)
                            {{-- Opens the edit form with status Separated, so the separation date is filled too. --}}
                            <button type="button" class="dropdown-item text-danger js-sheet-edit"
                                data-modal-id="{{ $tableConfig['modal_id'] }}"
                                data-title="Mark {{ $employee->name }} as Separated"
                                data-action="{{ route('employees.update', $employee) }}"
                                data-record="{{ json_encode($record) }}"
                                data-preset='@json(['employment_status' => 'inactive'])'
                                data-focus="separation_date">Mark Separated</button>
                        @endif
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                    data-modal-id="{{ $tableConfig['modal_id'] }}"
                    data-title="Edit Employee"
                    data-action="{{ route('employees.update', $employee) }}"
                    data-record="{{ json_encode($record) }}">
                    <i class="text-primary ti ti-pencil"></i>
                </button>
            </td>
        @endif
    </tr>
@endforeach
