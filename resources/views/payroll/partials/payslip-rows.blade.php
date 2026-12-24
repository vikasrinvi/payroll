@foreach($rows as $slip)
    <tr>
        <td class="server-table-select">
            <input type="checkbox" class="form-check-input" value="{{ $slip->id }}" data-st-row-select aria-label="Tick the payslip of {{ $slip->employee_name }}, {{ $slip->period_key }}">
        </td>
        <td class="fw-medium">{{ $slip->employee_code }}</td>
        <td>
            <div class="fw-medium">{{ $slip->employee_name }}</div>
            <div class="small text-muted">{{ $slip->designation ?: '-' }}</div>
        </td>
        <td>{{ $slip->department_name ?: '-' }}</td>
        <td class="text-nowrap">{{ \Carbon\Carbon::createFromFormat('Y-m', $slip->period_key)->format('M Y') }}</td>
        <td class="text-center">{{ rtrim(rtrim(number_format((float) $slip->payable_days, 1), '0'), '.') }}</td>
        <td class="text-end text-nowrap">{{ \App\Support\Money::format($slip->paidGross()) }}</td>
        <td class="text-end text-nowrap">{{ \App\Support\Money::format($slip->realDeductions()) }}</td>
        <td class="text-end text-nowrap fw-semibold">{{ \App\Support\Money::format($slip->net_pay) }}</td>
        @php
            $paid = (int) $slip->status === \App\Support\PayrollConstants::PAYROLL_PAID;
        @endphp
        <td><span class="badge bg-label-{{ $paid ? 'success' : 'warning' }}">{{ \App\Tables\PayslipsTable::statusOptions()[$slip->status] ?? '-' }}</span></td>
        @include('shared.audit-cell', ['record' => $slip])
        @if($tableConfig['features']['actions'] ?? true)
            <td class="text-nowrap">
                @permission('payslips.print')
                <a href="{{ route('payroll.payslips.print', ['ids' => [$slip->id]]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-icon" title="Print this payslip" data-payslip-one="{{ $slip->id }}">
                    <i class="text-primary ti ti-printer"></i>
                </a>
                @endpermission
                @if($paid)
                    <a href="{{ route('payroll.employees.payslip.download', $slip) }}" class="btn btn-sm btn-icon" title="Download this payslip">
                        <i class="text-success ti ti-download"></i>
                    </a>
                @endif
            </td>
        @endif
    </tr>
@endforeach
