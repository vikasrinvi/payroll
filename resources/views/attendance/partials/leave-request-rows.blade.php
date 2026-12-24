@foreach($rows as $leaveRequest)
    @php
        $record = [
            'employee_id' => $leaveRequest->employee_id,
            'leave_type_id' => $leaveRequest->leave_type_id,
            'start_date' => optional($leaveRequest->start_date)->format('Y-m-d'),
            'end_date' => optional($leaveRequest->end_date)->format('Y-m-d'),
            'reason' => $leaveRequest->reason,
            'message_subject' => $leaveRequest->message_subject,
            'message_body' => $leaveRequest->message_body,
            'status' => $leaveRequest->status,
        ];
        $statusClass = [
            \App\Support\PayrollConstants::LEAVE_PENDING => 'warning',
            \App\Support\PayrollConstants::LEAVE_APPROVED => 'success',
            \App\Support\PayrollConstants::LEAVE_REJECTED => 'danger',
        ][$leaveRequest->status] ?? 'secondary';
    @endphp
    <tr>
        <td>
            <span class="fw-medium">{{ optional($leaveRequest->employee)->name }}</span>
            <div class="text-muted">{{ optional($leaveRequest->employee)->employee_code }}</div>
        </td>
        <td>{{ optional($leaveRequest->leaveType)->name }}</td>
        <td>{{ optional($leaveRequest->start_date)->format('d M Y') }} - {{ optional($leaveRequest->end_date)->format('d M Y') }}</td>
        <td>{{ \App\Support\Money::format((float) $leaveRequest->days) }}</td>
        <td>{{ $leaveBalances[$leaveRequest->id] ?? '-' }}</td>
        <td><span class="badge bg-label-{{ $statusClass }}">{{ \App\Support\PayrollConstants::leaveStatusLabel($leaveRequest->status) }}</span></td>
        @include('shared.audit-cell', ['record' => $leaveRequest])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                @if($leaveRequest->status !== \App\Support\PayrollConstants::LEAVE_APPROVED)
                    <form method="POST" action="{{ route('leaves.requests.status', $leaveRequest) }}" data-ajax-form class="d-inline">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="{{ \App\Support\PayrollConstants::LEAVE_APPROVED }}">
                        <button type="submit" class="btn btn-sm btn-icon btn-label-success" title="Approve – approve this leave" aria-label="Approve leave">
                            <i class="ti ti-circle-check"></i>
                        </button>
                    </form>
                @endif
                @if($leaveRequest->status !== \App\Support\PayrollConstants::LEAVE_PENDING)
                    <form method="POST" action="{{ route('leaves.requests.status', $leaveRequest) }}" data-ajax-form class="d-inline">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="{{ \App\Support\PayrollConstants::LEAVE_PENDING }}">
                        <button type="submit" class="btn btn-sm btn-icon" title="Mark pending" aria-label="Mark pending">
                            <i class="text-warning ti ti-clock-hour-4"></i>
                        </button>
                    </form>
                @endif
                @if($leaveRequest->status !== \App\Support\PayrollConstants::LEAVE_REJECTED)
                    <form method="POST" action="{{ route('leaves.requests.status', $leaveRequest) }}" data-ajax-form class="d-inline" data-confirm="{{ __('messages.confirm.reject_leave') }}" data-confirm-title="{{ __('messages.confirm_titles.reject_leave') }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="{{ \App\Support\PayrollConstants::LEAVE_REJECTED }}">
                        <button type="submit" class="btn btn-sm btn-icon btn-label-danger" title="Reject – reject this leave" aria-label="Reject leave">
                            <i class="ti ti-circle-x"></i>
                        </button>
                    </form>
                @endif
                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                    data-modal-id="{{ $tableConfig['modal_id'] }}"
                    data-title="Edit Leave"
                    data-action="{{ route('leaves.requests.update', $leaveRequest) }}"
                    data-record='@json($record)'>
                    <i class="text-primary ti ti-pencil"></i>
                </button>
                <form method="POST" action="{{ route('leaves.requests.destroy', $leaveRequest) }}" data-ajax-form data-confirm="{{ __('messages.confirm.remove_leave_request') }}" data-confirm-title="{{ __('messages.confirm_titles.remove_leave_request') }}" data-confirm-irreversible class="d-inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-icon" title="Remove">
                        <i class="text-danger ti ti-trash"></i>
                    </button>
                </form>
            </td>
        @endif
    </tr>
@endforeach

