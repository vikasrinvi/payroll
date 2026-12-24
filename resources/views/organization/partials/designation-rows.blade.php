{{-- A click on a row (not its buttons) opens the Employees list filtered to that designation. --}}
@foreach($rows as $designation)
    @php
        $record = [
            'code' => $designation->code,
            'title' => $designation->title,
            'status' => $designation->status,
        ];
        $statusClass = $designation->status === \App\Support\PayrollConstants::STATUS_ACTIVE ? 'success' : 'secondary';
    @endphp
    <tr @if(isset($employeeLinks[$designation->id])) data-row-href="{{ $employeeLinks[$designation->id] }}" title="Show the {{ (int) $designation->employees_count }} employee(s) of {{ $designation->title }}" @endif>
        <td><span class="fw-medium">{{ $designation->code }}</span></td>
        <td>{{ $designation->title }}</td>
        <td>{{ (int) $designation->employees_count }}</td>
        <td><span class="badge bg-label-{{ $statusClass }}">{{ \App\Support\PayrollConstants::statusLabel($designation->status) }}</span></td>
        @include('shared.audit-cell', ['record' => $designation])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                    data-modal-id="{{ $tableConfig['modal_id'] }}"
                    data-title="Edit Designation"
                    data-action="{{ route('designations.update', $designation) }}"
                    data-record='@json($record)'>
                    <i class="text-primary ti ti-pencil"></i>
                </button>
                <form method="POST" action="{{ route('designations.destroy', $designation) }}" data-ajax-form data-confirm="{{ __('messages.confirm.remove_designation') }}" data-confirm-title="{{ __('messages.confirm_titles.remove_designation') }}" class="d-inline">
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
