{{-- Rows of a code + name master (Grade, Employee Category); routes from config('payroll.tables.*.route').
     A click on a row (not its buttons) opens the Employees list filtered to it. --}}
@php
    $employeeFilter = ($table['key'] ?? '') === 'grades' ? 'grade' : 'category';
@endphp
@foreach($rows as $row)
    @php
        $record = ['code' => $row->code, 'name' => $row->name, 'status' => $row->status];
        // An Employee Category also has its salary switches (Leave Pay Rule, PF, ESIC).
        $switches = $employeeFilter === 'category' ? $categorySwitches : [];
        foreach (array_keys($switches) as $switch) {
            $record[$switch] = $row->{$switch} === false ? 0 : 1;
        }
        $statusClass = $row->status === \App\Support\PayrollConstants::STATUS_ACTIVE ? 'success' : 'secondary';
    @endphp
    <tr @if(isset($employeeLinks[$row->id])) data-row-href="{{ $employeeLinks[$row->id] }}" title="Show the {{ $row->employees_count }} employee(s) of {{ $row->name }}" @endif>
        <td><span class="fw-medium">{{ $row->code }}</span></td>
        <td>{{ $row->name }}</td>
        <td>{{ $row->employees_count }}</td>
        @if($switches)
            {{-- What salary does for this category: green = on, grey struck out = off. --}}
            <td>
                @foreach(['leave_pay_rule' => 'Leave ÷ rule', 'pf_applicable' => 'PF', 'esic_applicable' => 'ESIC'] as $switch => $short)
                    @if($record[$switch])
                        <span class="badge bg-label-success" title="{{ $switches[$switch] }}: yes">{{ $short }}</span>
                    @else
                        <span class="badge bg-label-secondary text-decoration-line-through" title="{{ $switches[$switch] }}: no">{{ $short }}</span>
                    @endif
                @endforeach
            </td>
        @endif
        <td><span class="badge bg-label-{{ $statusClass }}">{{ \App\Support\PayrollConstants::statusLabel($row->status) }}</span></td>
        @include('shared.audit-cell', ['record' => $row])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                    data-modal-id="{{ $tableConfig['modal_id'] }}"
                    data-title="{{ $tableConfig['edit_title'] }}"
                    data-action="{{ route($tableConfig['route'] . '.update', $row->id) }}"
                    data-record='@json($record)'>
                    <i class="text-primary ti ti-pencil"></i>
                </button>
                    <form method="POST" action="{{ route($tableConfig['route'] . '.destroy', $row->id) }}" data-ajax-form
                          data-confirm="Delete &quot;{{ $row->name }}&quot;? Employees who have it keep showing it; it is no longer offered in the list."
                          data-confirm-title="Delete?" class="d-inline">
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
