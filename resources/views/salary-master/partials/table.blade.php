@php
    $money = function ($amount) {
        return \App\Support\Money::format((float) $amount);
    };
@endphp
<tbody data-salary-table-body data-total="{{ $employees->total() }}">
    @forelse($employees as $employee)
        @php
            $rates = $employee->salaryRates;
            // Worked out in SalaryMasterRepository::tableRows().
            $current = $salaryRows[$employee->id]['current'] ?? null;
            $hasHistory = $rates->isNotEmpty();
            $isSeparated = $employee->status === \App\Support\PayrollConstants::EMPLOYEE_SEPARATED;
        @endphp
        <tr class="salary-master-row {{ $hasHistory ? 'is-expandable' : 'is-disabled' }}"
            @if($hasHistory)
                data-salary-row="{{ $employee->id }}" tabindex="0" role="button" aria-expanded="false"
                aria-controls="salaryHistory{{ $employee->id }}" title="Click to see salary history"
            @else
                aria-disabled="true" title="No salary history yet"
            @endif>
            <td class="salary-master-chevron">
                @if($hasHistory)
                    <i class="ti ti-chevron-right"></i>
                @endif
            </td>
            {{-- 1, 2, 3… in the list's order (sequence number first), counted on from the earlier pages. --}}
            <td class="fw-medium">{{ $employees->firstItem() + $loop->index }}</td>
            <td>
                <span class="fw-medium">{{ $employee->name }}</span>
                @if($isSeparated)
                    <span class="badge bg-label-secondary ms-1">Inactive</span>
                @endif
                <div class="text-muted small">{{ $employee->employee_code }} · {{ $employee->designation ?: 'No designation' }}</div>
            </td>
            <td class="text-muted">{{ $employee->department_name ?: '-' }}</td>
            <td>
                @if($current)
                    <div class="fw-medium">{{ $money($current->gross_monthly) }}</div>
                    {{-- Every head by its own name (also the ones reports show inside Other). --}}
                    <div class="small text-muted">{{ $current->rates->filter(function ($rate) { return $rate->head->isAdd(); })->map(function ($rate, $code) use ($current, $money) {
                        return $rate->head->name . ' ' . $money($current->amount($code));
                    })->implode(' · ') }}</div>
                @else
                    <span class="badge bg-label-warning">Salary not set</span>
                @endif
            </td>
            <td>
                @if($current)
                    {{ optional($current->effective_from)->format('d M Y') }}
                    <div class="small text-muted">latest change</div>
                @else
                    <span class="text-muted">-</span>
                @endif
            </td>
            <td class="text-center">
                <span class="badge rounded-pill {{ $hasHistory ? 'bg-label-primary' : 'bg-label-secondary' }}">{{ $employee->salary_rates_count }}</span>
            </td>
        </tr>
        @if($hasHistory)
            <tr class="salary-master-detail d-none" id="salaryHistory{{ $employee->id }}" data-salary-detail="{{ $employee->id }}">
                <td></td>
                <td colspan="6">
                    <div class="salary-history-panel">
                        @php($history = $salaryRows[$employee->id]['history'])
                        {{-- First 5 of each; the employee's history page has them all. --}}
                        @include('salary-master.partials.history-tables', [
                            'employee' => $employee,
                            'heads' => $history['heads'],
                            'changes' => $history['changes']->take(5),
                            'changesTotal' => $history['changes']->count(),
                            'rates' => $history['rates']->take(5),
                            'ratesTotal' => $history['rates']->count(),
                            'moreUrl' => route('salary-master.history', $employee),
                        ])
                    </div>
                </td>
            </tr>
        @endif
    @empty
        <tr>
            <td colspan="7" class="text-center text-muted py-5">
                No employee matches this search or filter.
            </td>
        </tr>
    @endforelse
</tbody>
<tfoot data-salary-table-footer>
    <tr>
        <td colspan="7">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="text-muted small">
                    Showing {{ $employees->firstItem() ?: 0 }} to {{ $employees->lastItem() ?: 0 }} of {{ $employees->total() }} employees
                </div>
                @if($employees->lastPage() > 1)
                    @include('shared.pager', ['current' => $employees->currentPage(), 'last' => $employees->lastPage(), 'attr' => 'data-salary-page', 'nextAttr' => 'data-salary-next', 'label' => 'Salary master pages'])
                @endif
            </div>
        </td>
    </tr>
</tfoot>
