{{--
    Payroll Reports → Salary Register shown as a Paysheet: the Paysheet page's layout for every month from
    "From" to "To" on one sheet (month and year where SL No. is, each employee's months one under the other).
    Columns, page, Print and Download work as on the Paysheet page; files are made by ReportExportJob.
--}}
@php
    $money = function ($value) {
        return \App\Support\Money::format($value);
    };
    $printedOn = now()->timezone(config('payroll.display_timezone'));
    $groups = \App\Support\PaysheetColumns::groups($sheet, $totals, $leaveCodes);
    $visible = count(array_filter($groups, function ($group) { return $group[1]; }));
    $menuLabel = function (array $headings) {
        return implode(' / ', $headings);
    };
    $employees = $sheet->map(function ($line) { return optional($line['employee'])->id; })->unique()->count();
    $downloadParams = array_diff_key($params, array_flip(['page', 'per_page']));
@endphp
<div class="card report-result-card" data-report-loaded data-report-paysheet>
    <div class="card-header">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <h5 class="mb-1">{{ $title }} <span class="badge bg-label-primary align-middle">Paysheet</span></h5>
                <div class="report-summary-chips">
                    @foreach($summary as $part)
                        <span class="badge bg-label-secondary">{{ $part }}</span>
                    @endforeach
                </div>
            </div>
            <div class="text-muted small text-end">
                Generated {{ $printedOn->format('d M Y, h:i A') }}
            </div>
        </div>
    </div>
    <div class="card-body pt-3">
        <div data-col-table="report-paysheet-v1" data-print-title="{{ $sheetTitle }}" data-download-url="{{ route('payroll-reports.export', $downloadParams) }}">
            <div class="paysheet-summary mb-3">
                <div class="paysheet-summary-item">
                    <div class="paysheet-summary-label">Months</div>
                    <div class="paysheet-summary-value">{{ $months }}</div>
                    <div class="paysheet-summary-note">{{ $sheet->count() }} salary {{ $sheet->count() === 1 ? 'line' : 'lines' }}</div>
                </div>
                <div class="paysheet-summary-item">
                    <div class="paysheet-summary-label">Employees</div>
                    <div class="paysheet-summary-value">{{ $employees }}</div>
                    <div class="paysheet-summary-note">{{ $transferred }} transferred · {{ $sheet->count() - $transferred }} draft</div>
                </div>
                <div class="paysheet-summary-item">
                    <div class="paysheet-summary-label">Gross</div>
                    <div class="paysheet-summary-value">{{ $money($totals['gross']) }}</div>
                    <div class="paysheet-summary-note">Deductions − {{ $money($totals['deductions']) }}</div>
                </div>
                <div class="paysheet-summary-item is-net">
                    <div class="paysheet-summary-label">Net payable</div>
                    <div class="paysheet-summary-value">{{ $money($totals['net']) }}</div>
                    <div class="paysheet-summary-note">All months together</div>
                </div>
            </div>

            <div class="paysheet-toolbar mb-2">
                <div class="small text-muted">Same as the Paysheet page, month by month. Click a heading to sort.</div>
                @include('payroll.partials.paysheet-actions')
            </div>

            @include('payroll.partials.paysheet-table', ['emptyText' => 'No salary for these options. Try other months, remove a condition, or choose "All" employees.'])
        </div>
    </div>
</div>
