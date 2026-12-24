{{--
    The paysheet table (old system's layout: each column holds several headings one under the other), used by
    the payroll run view and by Payroll Reports → Salary Register shown as a paysheet. Needs $groups, $visible,
    $sheet, $company, $printedOn, $sheetHeading (printed title) and $emptyText.
--}}
<div class="table-responsive border rounded paysheet-scroll">
    <table data-sortable class="table table-sm table-bordered align-top mb-0 paysheet-table" data-print-body>
        <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
            {{-- Printed on top of every page; not shown here. --}}
            <tr class="d-none" data-print-only>
                <th colspan="{{ $visible }}" data-print-colspan data-no-sort style="text-align:center;">
                    <div style="font-size:22px; font-weight:800; letter-spacing:2px; line-height:1.25;">{{ \App\Support\CompanyName::html($company, \App\Support\CompanyName::CASE_UPPER) }}</div>
                    <div style="font-size:15px; font-weight:bold; letter-spacing:2px; margin-top:3px;">{{ $sheetHeading }}</div>
                    <div style="font-weight:normal; display:flex; justify-content:space-between; margin-top:3px;">
                        <span></span>
                        <span>Printed On: {{ strtoupper($printedOn->format('d-M-y H:i:s')) }} <b data-page-number style="margin-left:14px;"></b></span>
                    </div>
                </th>
            </tr>
            {{-- Two header rows: a band heading (Earnings…) over its columns, the others take both rows. --}}
            @php
                $bands = \App\Support\PaysheetColumns::bands(array_keys($groups));
                $headCell = function (string $key, int $rows) use ($groups) {
                    [$headings, $shown, $right] = $groups[$key];

                    return new \Illuminate\Support\HtmlString('<th data-col="' . e($key) . '" rowspan="' . $rows . '" class="paysheet-stack ' . ($right ? 'text-end' : '') . ' ' . ($shown ? '' : 'd-none') . '">'
                        . '<div class="paysheet-lines' . (collect($headings)->contains([\App\Support\PaysheetColumns::class, 'isMark']) ? ' has-mark' : '') . '">' . collect($headings)->map(function ($heading, $index) { return '<div data-line="' . $index . '"' . (\App\Support\PaysheetColumns::isMark($heading) ? ' class="paysheet-mark"' : '') . '>' . e($heading) . '</div>'; })->implode('') . '</div></th>');
                };
            @endphp
            <tr>
                @foreach($bands as [$bandLabel, $bandKeys])
                    @if($bandLabel === '')
                        @foreach($bandKeys as $key){{ $headCell($key, 2) }}@endforeach
                    @else
                        @php $bandShown = count(array_filter($bandKeys, function ($key) use ($groups) { return $groups[$key][1]; })); @endphp
                        <th data-no-sort colspan="{{ max(1, $bandShown) }}" data-band="{{ implode(' ', $bandKeys) }}" class="paysheet-band text-center {{ $bandShown ? '' : 'd-none' }}">{{ $bandLabel }}</th>
                    @endif
                @endforeach
                <th rowspan="2" data-no-print data-no-sort></th>
            </tr>
            <tr>
                @foreach($bands as [$bandLabel, $bandKeys])
                    @if($bandLabel !== '')
                        @foreach($bandKeys as $key){{ $headCell($key, 1) }}@endforeach
                    @endif
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($sheet as $index => $line)
                <tr>
                    @foreach($groups as $key => [$headings, $shown, $right, $lines])
                        <td data-col="{{ $key }}" class="paysheet-stack {{ $right ? 'text-end' : '' }} {{ $shown ? '' : 'd-none' }} {{ $key === 'sign' ? 'paysheet-sign' : '' }}">
                            <div class="paysheet-lines">@foreach($lines($line, $index) as $text)<div data-line="{{ $loop->index }}">{{ $text === '' ? " " : $text }}</div>@endforeach</div>
                        </td>
                    @endforeach
                    <td class="text-end" data-no-print>
                        @if($line['row']->status === \App\Support\PayrollConstants::PAYROLL_PAID)
                            <a href="{{ route('payroll.employees.payslip.download', $line['row']) }}" class="btn btn-sm btn-icon" title="Download payslip"><i class="ti ti-download text-success"></i></a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($groups) + 1 }}" class="text-center text-muted">{{ $emptyText }}</td></tr>
            @endforelse
        </tbody>
        @if($sheet->isNotEmpty())
            <tfoot class="table-light fw-semibold">
                <tr>
                    @foreach($groups as $key => [$headings, $shown, $right, $lines, $totalLines])
                        <td data-col="{{ $key }}" class="paysheet-stack {{ $right ? 'text-end' : '' }} {{ $shown ? '' : 'd-none' }}">
                            @if($key === 'employee')
                                <div>{{ \App\Support\PaysheetColumns::totalLabel($sheet) }}</div>
                            @elseif($totalLines)
                                <div class="paysheet-lines">@foreach($totalLines as $text)<div data-line="{{ $loop->index }}">{{ $text === '' ? ' ' : $text }}</div>@endforeach</div>
                            @endif
                        </td>
                    @endforeach
                    <td data-no-print></td>
                </tr>
            </tfoot>
        @endif
    </table>
</div>
