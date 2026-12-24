@php
    $canManage = $can('payroll_components.manage');
    $effects = $treatmentEffects;
@endphp
@foreach($rows as $treatment)
    @php
        $record = ['code' => $treatment->code, 'name' => $treatment->name, 'effect' => $treatment->effect];
    @endphp
    <tr>
        <td class="fw-medium">{{ $treatment->name }}</td>
        <td class="text-muted">{{ $treatment->code }}</td>
        <td>{{ $effects[$treatment->effect] ?? $treatment->effect }}</td>
        <td>{{ $treatment->components_count }} rule(s)</td>
        @include('shared.audit-cell', ['record' => $treatment])
        @if($tableConfig['features']['actions'] ?? true)
            <td class="text-nowrap">
                @if($canManage)
                    <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                        data-modal-id="{{ $tableConfig['modal_id'] }}"
                        data-title="Edit Salary Treatment"
                        data-action="{{ route('payroll-components.salary-treatments.update', $treatment) }}"
                        data-record='@json($record)'
                        title="Edit">
                        <i class="text-primary ti ti-pencil"></i>
                    </button>
                    @if($treatment->components_count === 0)
                        <form method="POST" action="{{ route('payroll-components.salary-treatments.destroy', $treatment) }}" data-ajax-form class="d-inline"
                              data-confirm="Remove the salary treatment &quot;{{ $treatment->name }}&quot;?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-icon" title="Remove"><i class="text-danger ti ti-trash"></i></button>
                        </form>
                    @endif
                @endif
            </td>
        @endif
    </tr>
@endforeach
