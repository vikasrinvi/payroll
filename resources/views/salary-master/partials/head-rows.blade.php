@php
    $canManage = $can('salary_heads.manage');
@endphp
@foreach($rows as $head)
    @php
        $record = ['name' => $head->name, 'sequence' => $head->sequence, 'add_deduct' => $head->add_deduct, 'is_other' => $head->is_other ? 1 : 0, 'is_active' => $head->is_active ? 1 : 0,
            'categories' => $categoryInfo[$head->id]['categories'] ?? []];
        // From App\Tables\SalaryHeadsTable (CategoryLinkedRows): a category user changes only their own heads.
        $canChangeHead = $canManage && ($categoryInfo[$head->id]['can_change'] ?? false);
    @endphp
    <tr class="{{ $head->is_active ? '' : 'text-muted' }}">
        <td>{{ $head->sequence }}</td>
        <td>
            <span class="fw-medium">{{ $head->name }}</span>
            @if($head->is_system)
                <span class="badge bg-label-secondary ms-1" title="Built-in: cannot be removed">Built-in</span>
            @endif
        </td>
        <td>
            @if(($categoryInfo[$head->id]['categories'] ?? []))
                <span class="badge bg-label-info">{{ $categoryInfo[$head->id]['label'] }}</span>
            @else
                <span class="text-muted">All categories</span>
            @endif
        </td>
        <td><span class="badge bg-label-{{ $head->isAdd() ? 'success' : 'danger' }}">{{ $addDeductOptions[$head->add_deduct] }}</span></td>
        <td>{{ $head->shownIn() }}</td>
        <td><span class="badge bg-label-{{ $head->is_active ? 'success' : 'secondary' }}">{{ $head->is_active ? 'Active' : 'Inactive' }}</span></td>
        <td class="text-center">{{ $head->rates_count }}</td>
        @include('shared.audit-cell', ['record' => $head])
        @if($tableConfig['features']['actions'] ?? true)
            <td class="text-nowrap">
                @if($canChangeHead)
                    <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                        data-modal-id="{{ $tableConfig['modal_id'] }}"
                        data-title="Edit Salary Head"
                        data-action="{{ route('salary-master.heads.update', $head) }}"
                        data-record='@json($record)'
                        title="Edit">
                        <i class="text-primary ti ti-pencil"></i>
                    </button>
                    @if(! $head->is_system)
                        {{-- Allowed even when employees have it: their old salaries and history keep it. --}}
                        <form method="POST" action="{{ route('salary-master.heads.destroy', $head) }}" data-ajax-form class="d-inline"
                              data-confirm="{{ $head->rates_count ? __('messages.salary_master.head_delete_used', ['name' => $head->name, 'count' => $head->rates_count]) : __('messages.salary_master.head_delete', ['name' => $head->name]) }}">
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
