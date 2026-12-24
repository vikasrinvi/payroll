{{-- A click on a row (not its buttons) opens the Employees list filtered to that department. --}}
@foreach($rows as $department)
    @php
        $record = [
            'code' => $department->code,
            'name' => $department->name,
            'status' => $department->status,
        ];
        $statusClass = $department->status === \App\Support\PayrollConstants::STATUS_ACTIVE ? 'success' : 'secondary';
    @endphp
    <tr @if(isset($employeeLinks[$department->id])) data-row-href="{{ $employeeLinks[$department->id] }}" title="Show the {{ $department->employees_count }} employee(s) of {{ $department->name }}" @endif>
        <td><span class="fw-medium">{{ $department->code }}</span></td>
        <td>{{ $department->name }}</td>
        <td>{{ $department->employees_count }}</td>
        <td><span class="badge bg-label-{{ $statusClass }}">{{ \App\Support\PayrollConstants::statusLabel($department->status) }}</span></td>
        @include('shared.audit-cell', ['record' => $department])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                    data-modal-id="{{ $tableConfig['modal_id'] }}"
                    data-title="Edit Department"
                    data-action="{{ route('departments.update', $department) }}"
                    data-record='@json($record)'>
                    <i class="text-primary ti ti-pencil"></i>
                </button>
                <form method="POST" action="{{ route('departments.destroy', $department) }}" data-ajax-form data-confirm="{{ __('messages.confirm.remove_department') }}" data-confirm-title="{{ __('messages.confirm_titles.remove_department') }}" class="d-inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-icon" title="Delete">
                        <i class="text-danger ti ti-trash"></i>
                    </button>
                </form>
            </td>
        @endif
    </tr>
@endforeach
