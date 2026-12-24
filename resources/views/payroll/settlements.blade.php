@php
    $money = function ($value) {
        return \App\Support\Money::format($value);
    };
@endphp

<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Payroll /</span> Full &amp; Final @include('shared.page-help', ['key' => 'settlements'])</h4>
    <p class="text-muted mb-0">Employees who left or are serving notice, and what is settled with each.</p>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr><th>Employee</th><th>Department</th><th>Status</th><th>Last working day</th><th>Settlement</th><th class="text-end">Net payable</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
                @forelse($employees as $employee)
                    @php $settlement = $settlements->get($employee->id); @endphp
                    <tr>
                        <td>
                            <div class="fw-medium">{{ $employee->name }}</div>
                            <div class="small text-muted">{{ $employee->employee_code }}</div>
                        </td>
                        <td>{{ optional($employee->department)->name ?: '-' }}</td>
                        <td>{{ \App\Support\PayrollConstants::employeeStatusLabel($employee->status) }}</td>
                        <td class="text-nowrap">{{ optional($employee->separation_date)->format('d M Y') ?: '-' }}</td>
                        <td>
                            @if(! $settlement)
                                <span class="badge bg-label-secondary">Not started</span>
                            @elseif($settlement->isSettled())
                                <span class="badge bg-label-success">Settled</span>
                                <div class="small text-muted">{{ $settlement->settled_at->timezone(config('payroll.display_timezone'))->format('d M Y') }}</div>
                            @else
                                <span class="badge bg-label-warning">Draft</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap fw-semibold">{{ $settlement ? $money($settlement->net_payable) : '-' }}</td>
                        <td class="text-end">
                            <a href="{{ route('settlements.show', $employee) }}" data-ajax-link class="btn btn-sm btn-label-primary">
                                {{ $settlement ? 'Open' : 'Prepare' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No employee is separated or serving notice. Mark an employee as Separated (Employees → ⋮) to settle with them here.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
