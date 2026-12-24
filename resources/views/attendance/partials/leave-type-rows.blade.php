@foreach($rows as $leaveType)
    @php
        $record = [
            'code' => $leaveType->code,
            'name' => $leaveType->name,
            'is_paid' => $leaveType->is_paid ? 1 : 0,
            'annual_quota' => $leaveType->annual_quota,
            'status' => $leaveType->status,
        ];
        $statusClass = $leaveType->status === \App\Support\PayrollConstants::STATUS_ACTIVE ? 'success' : 'secondary';
    @endphp
    <tr>
        <td><span class="fw-medium">{{ $leaveType->code }}</span></td>
        <td>{{ $leaveType->name }}</td>
        <td><span class="badge bg-label-{{ $leaveType->is_paid ? 'success' : 'danger' }}">{{ $leaveType->is_paid ? 'Paid' : 'Unpaid' }}</span></td>
        <td>{{ \App\Support\Money::format((float) $leaveType->annual_quota) }}</td>
        <td><span class="badge bg-label-{{ $statusClass }}">{{ \App\Support\PayrollConstants::statusLabel($leaveType->status) }}</span></td>
        @include('shared.audit-cell', ['record' => $leaveType])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                    data-modal-id="{{ $tableConfig['modal_id'] }}"
                    data-title="Edit Leave Type"
                    data-action="{{ route('leaves.types.update', $leaveType) }}"
                    data-record='@json($record)'>
                    <i class="text-primary ti ti-pencil"></i>
                </button>
                <form method="POST" action="{{ route('leaves.types.destroy', $leaveType) }}" data-ajax-form data-confirm="{{ __('messages.confirm.inactive_leave_type') }}" data-confirm-title="{{ __('messages.confirm_titles.inactive_leave_type') }}" class="d-inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-icon" title="Mark inactive">
                        <i class="text-danger ti ti-ban"></i>
                    </button>
                </form>
            </td>
        @endif
    </tr>
@endforeach

