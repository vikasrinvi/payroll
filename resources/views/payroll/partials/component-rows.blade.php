@foreach($rows as $component)
    @php
        $record = [
            'code' => $component->code,
            'name' => $component->name,
            'component_type' => $component->component_type,
            'salary_treatment_id' => $component->salary_treatment_id,
            'calculation_type' => $component->calculation_type,
            'formula' => $component->formula,
            'amount' => (string) $component->amount,
            'sequence' => (string) $component->sequence,
            'is_active' => $component->is_active ? '1' : '0',
            'categories' => $categoryInfo[$component->id]['categories'] ?? [],
        ];
        // From App\Tables\PayrollComponentsTable (CategoryLinkedRows): a category user changes only their own rules.
        $canChangeRule = $categoryInfo[$component->id]['can_change'] ?? false;
        $typeClass = [
            'earning' => 'success',
            'deduction' => 'danger',
            'contribution' => 'info',
            'provision' => 'warning',
        ][$component->component_type] ?? 'secondary';
    @endphp
    <tr>
        <td>{{ $component->sequence }}</td>
        <td>
            <span class="fw-medium">{{ $component->name }}</span>
            <div class="text-muted">{{ $component->code }}</div>
        </td>
        <td>
            @if(($categoryInfo[$component->id]['categories'] ?? []))
                <span class="badge bg-label-info">{{ $categoryInfo[$component->id]['label'] }}</span>
            @else
                <span class="text-muted">All categories</span>
            @endif
        </td>
        <td><span class="badge bg-label-{{ $typeClass }}">{{ ucfirst($component->component_type) }}</span></td>
        <td>{{ optional($component->salaryTreatment)->name ?: ($payTreatmentLabels[$component->pay_treatment] ?? ucfirst(str_replace('_', ' ', $component->pay_treatment))) }}</td>
        <td>
            {{-- What the line does in plain words, then the exact rule. --}}
            <div>{{ \App\Support\FormulaText::explain($component->code, $component->formula, $component->calculation_type) }}</div>
            @if($component->calculation_type === 'fixed')
                <div class="small text-muted">Fixed: {{ \App\Support\Money::format($component->amount) }}</div>
            @else
                <div class="small text-muted"><code>{{ $component->formula }}</code></div>
            @endif
        </td>
        <td><span class="badge bg-label-{{ $component->is_active ? 'success' : 'secondary' }}">{{ $component->is_active ? 'Active' : 'Inactive' }}</span></td>
        @include('shared.audit-cell', ['record' => $component])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                @if(! $canChangeRule)
                    <i class="ti ti-lock text-muted" title="{{ __('messages.rbac.shared_rule') }}"></i>
                @else
                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                    data-modal-id="{{ $tableConfig['modal_id'] }}"
                    data-title="Edit Payroll Rule"
                    data-action="{{ route('payroll-components.update', $component) }}"
                    data-record='@json($record)'>
                    <i class="text-primary ti ti-pencil"></i>
                </button>
                @if($component->is_active)
                    <form method="POST" action="{{ route('payroll-components.destroy', $component) }}" data-ajax-form data-confirm="{{ __('messages.confirm.remove_component') }}" data-confirm-title="{{ __('messages.confirm_titles.remove_component') }}" class="d-inline">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-icon" title="Mark inactive">
                            <i class="text-danger ti ti-ban"></i>
                        </button>
                    </form>
                @else
                    <form method="POST" action="{{ route('payroll-components.activate', $component) }}" data-ajax-form class="d-inline">
                        @csrf
                        @method('PUT')
                        <button type="submit" class="btn btn-sm btn-icon" title="Activate">
                            <i class="text-success ti ti-circle-check"></i>
                        </button>
                    </form>
                @endif
                @endif
            </td>
        @endif
    </tr>
@endforeach
