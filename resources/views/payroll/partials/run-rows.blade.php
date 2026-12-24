@foreach($rows as $run)
    @php
        $statusClass = [
            \App\Support\PayrollConstants::PAYROLL_PAID => 'success',
            \App\Support\PayrollConstants::PAYROLL_DRAFT => 'warning',
        ][$run->status] ?? 'info';
    @endphp
    <tr>
        <td>
            <span class="fw-medium">#{{ $run->id }}</span>
            <div class="text-muted">Revision {{ $run->revision }}</div>
        </td>
        <td>{{ $run->period_key ? \Carbon\Carbon::createFromFormat('Y-m', $run->period_key)->format('M Y') : '-' }}</td>
        <td>{{ $run->employees_count }}</td>
        <td>{{ \App\Support\Money::format((float) $run->employees_sum_gross_pay - (float) $run->before_joining_sum) }}</td>
        <td>{{ \App\Support\Money::format((float) $run->employees_sum_total_deductions - (float) $run->before_joining_sum) }}</td>
        <td><strong>{{ \App\Support\Money::format($run->employees_sum_net_pay) }}</strong></td>
        <td><span class="badge bg-label-{{ $statusClass }}">{{ \App\Support\PayrollConstants::payrollStatusLabel($run->status) }}</span></td>
        @include('shared.audit-cell', ['record' => $run])
        @if($tableConfig['features']['actions'] ?? true)
            <td>
                <a href="{{ route('payroll.runs.show', $run->id) }}" data-view-modal data-view-size="wide" data-title="Payroll run #{{ $run->id }} – {{ $run->period_key ? \Carbon\Carbon::createFromFormat('Y-m', $run->period_key)->format('F Y') : '' }}" class="btn btn-sm btn-icon" title="View this run">
                    <i class="text-primary ti ti-eye"></i>
                </a>
            </td>
        @endif
    </tr>
@endforeach
