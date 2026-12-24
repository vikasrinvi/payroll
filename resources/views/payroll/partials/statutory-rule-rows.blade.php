@php
    $rate = function ($value) {
        return rtrim(rtrim(number_format(((float) $value) * 100, 4), '0'), '.') . '%';
    };
@endphp
@foreach($rows as $rule)
    @php
        $record = [
            'rule_type' => $rule->rule_type,
            'name' => $rule->name,
            'effective_from' => optional($rule->effective_from)->format('Y-m-d'),
            'effective_to' => optional($rule->effective_to)->format('Y-m-d'),
            'wage_basis_id' => $rule->wage_basis_id,
            'wage_ceiling' => (string) $rule->wage_ceiling,
            'employee_rate' => \App\Support\Percent::show($rule->employee_rate),
            'employer_rate' => \App\Support\Percent::show($rule->employer_rate),
            'pension_rate' => \App\Support\Percent::show($rule->pension_rate),
            'status' => $rule->status,
        ];
    @endphp
    <tr>
        <td><span class="badge bg-label-{{ $rule->rule_type === 'pf' ? 'info' : 'warning' }}">{{ strtoupper($rule->rule_type) }}</span></td>
        <td>
            <span class="fw-medium">{{ $rule->name }}</span>
            <div class="text-muted">{{ optional($rule->effective_from)->format('d M Y') }} to {{ $rule->effective_to ? $rule->effective_to->format('d M Y') : 'Current' }}</div>
            {{-- What the rule does, in plain words. --}}
            <div class="small mt-1">{{ $rule->plainText() }}</div>
        </td>
        <td>{{ $rule->wageBasisLabel() }}</td>
        <td>{{ $rule->wage_ceiling ? \App\Support\Money::format((float) $rule->wage_ceiling) : 'No ceiling' }}</td>
        <td>
            Employee {{ $rate($rule->employee_rate) }}
            <div class="small text-muted">Employer {{ $rate($rule->employer_rate) }} · Pension {{ $rate($rule->pension_rate) }}</div>
        </td>
        <td><span class="badge bg-label-{{ $rule->status === \App\Support\PayrollConstants::STATUS_ACTIVE ? 'success' : 'secondary' }}">{{ \App\Support\PayrollConstants::statusLabel($rule->status) }}</span></td>
        @include('shared.audit-cell', ['record' => $rule])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                <button type="button" class="btn btn-sm btn-icon js-sheet-edit"
                    data-modal-id="{{ $tableConfig['modal_id'] }}"
                    data-title="Edit Statutory Rule"
                    data-action="{{ route('payroll-rules.update', $rule) }}"
                    data-record='@json($record)'>
                    <i class="text-primary ti ti-pencil"></i>
                </button>
                @if($rule->status === \App\Support\PayrollConstants::STATUS_ACTIVE)
                    <form method="POST" action="{{ route('payroll-rules.destroy', $rule) }}" data-ajax-form data-confirm="{{ __('messages.confirm.remove_statutory_rule') }}" data-confirm-title="{{ __('messages.confirm_titles.remove_statutory_rule') }}" class="d-inline">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-icon" title="Mark inactive">
                            <i class="text-danger ti ti-ban"></i>
                        </button>
                    </form>
                @else
                    <form method="POST" action="{{ route('payroll-rules.activate', $rule) }}" data-ajax-form class="d-inline">
                        @csrf
                        @method('PUT')
                        <button type="submit" class="btn btn-sm btn-icon" title="Activate">
                            <i class="text-success ti ti-circle-check"></i>
                        </button>
                    </form>
                @endif
            </td>
        @endif
    </tr>
@endforeach
