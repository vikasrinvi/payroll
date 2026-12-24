@php
    $columns = $result['columns'];
    $numericTypes = array_merge($reportNumericTypes, ['percent']);
    $isNumeric = function ($column) use ($numericTypes) {
        return in_array($column['type'], $numericTypes, true);
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $result['title'] }}</title>
    <style>
        /* Page number on top of every page. */
        @page { size: {{ $pageSize }}; margin: 10mm; @top-right { content: "Page " counter(page) " of " counter(pages); font-family: Arial, Helvetica, sans-serif; font-size: 9px; color: #555; } }
        * { box-sizing: border-box; }
        body { color: #1f2328; font-family: Arial, Helvetica, sans-serif; font-size: 9px; margin: 0; }
        /* Tried first: every cell on one line (see the script at the end). */
        table.one-line tbody td, table.one-line thead tr:not(.report-title) th { white-space: nowrap; }
        table { border-collapse: collapse; width: 100%; margin-left: auto; margin-right: auto; }
        /* As on the paysheet: company, report name and Printed On on top of every page. */
        .report-title th { background: #fff; color: #222; font-weight: 400; padding: 0 0 6px; text-align: center; }
        .report-title .company { font-size: 22px; font-weight: 800; letter-spacing: 2px; line-height: 1.25; }
        .report-title .name { font-size: 15px; font-weight: 700; letter-spacing: 2px; margin-top: 3px; }
        .report-title .line { display: flex; font-size: 9px; gap: 16px; justify-content: space-between; margin-top: 3px; text-align: left; }
        .report-title .line span:last-child { flex: 0 0 auto; }
        thead { display: table-header-group; }
        tfoot { display: table-row-group; }
        tr { page-break-inside: avoid; }
        th { background: #2f3349; color: #fff; font-weight: 600; padding: 4px 4px; text-align: left; }
        td { border-bottom: 1px solid #e6e6ea; padding: 3px 4px; vertical-align: top; }
        tbody tr:nth-child(even) td { background: #fafafb; }
        .num { text-align: right; white-space: nowrap; }
        .sl { color: #888; width: 22px; }
        .group td { background: #fdecea !important; color: #8f2a20; font-weight: 700; }
        .subtotal td { background: #f4f4f6 !important; border-top: 1px solid #c9c9d1; font-weight: 700; }
        .total td { background: #2f3349 !important; color: #fff; font-weight: 700; }
        .foot { color: #777; display: flex; justify-content: space-between; margin-top: 8px; }
        .empty { border: 1px dashed #ccc; color: #777; padding: 24px; text-align: center; }
        tr.emp-first td { border-top: 1.5px solid #888; }
        td.emp-cell { vertical-align: top; font-weight: 600; }
        td.sl { vertical-align: top; }
        tr.shade-0 td { background: #f3f7ff; } tr.shade-1 td { background: #f1faf4; } tr.shade-2 td { background: #fff7ec; }
        tr.shade-3 td { background: #f7f3ff; } tr.shade-4 td { background: #eefaf9; } tr.shade-5 td { background: #fff2f5; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    </style>
</head>
<body>
    <table>
        <thead>
            <tr class="report-title">
                <th colspan="{{ count($columns) + 1 }}">
                    <div class="company">{{ \App\Support\CompanyName::html($company, \App\Support\CompanyName::CASE_UPPER) }}</div>
                    <div class="name">{{ mb_strtoupper($result['title']) }}</div>
                    <div class="line">
                        <span>{{ implode(' · ', $result['summary']) }} · Records: {{ \App\Support\Money::format($result['row_count'], 0) }}</span>
                        <span>Printed On: {{ strtoupper($printedOn->format('d-M-y H:i:s')) }}</span>
                    </div>
                </th>
            </tr>
            @if($columns && $result['row_count'] !== 0)
                <tr>
                    <th class="sl">Sr. No.</th>
                    @foreach($columns as $column)
                        <th class="{{ $isNumeric($column) ? 'num' : '' }}">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            @endif
        </thead>
        @if($result['row_count'] === 0 || ! $columns)
            <tbody><tr><td colspan="{{ count($columns) + 1 }}" class="empty">No data for the chosen options.</td></tr></tbody>
        @else
            <tbody>
                @php $serial = 0; @endphp
                @foreach($result['lines'] as $line)
                    @if($line['kind'] === 'group')
                        <tr class="group"><td colspan="{{ count($columns) + 1 }}">{{ $line['label'] }} ({{ $line['count'] }})</td></tr>
                    @elseif($line['kind'] === 'subtotal')
                        <tr class="subtotal">
                            <td></td>
                            @foreach($columns as $key => $column)
                                <td class="{{ $isNumeric($column) ? 'num' : '' }}">
                                    @if($loop->first){{ $line['label'] }}@elseif(array_key_exists($key, $line['values'])){{ \App\Support\ReportValue::format($line['values'][$key], $column['type']) }}@endif
                                </td>
                            @endforeach
                        </tr>
                    @else
                        @php
                            $serial = $line['serial'] ?? $serial + 1;
                            $span = $line['span'] ?? null;
                            $merged = $line['merged'] ?? [];
                        @endphp
                        <tr class="{{ $span > 1 ? 'emp-first' : '' }} {{ !empty($result['params']['merge_employee']) ? 'shade-' . ($serial % 6) : '' }}">
                            @if($span !== 0)
                                <td class="sl" @if($span > 1) rowspan="{{ $span }}" @endif>{{ $serial }}</td>
                            @endif
                            @foreach($columns as $key => $column)
                                @continue($span === 0 && in_array($key, $merged, true))
                                <td class="{{ $isNumeric($column) ? 'num' : '' }} {{ $span > 1 && in_array($key, $merged, true) ? 'emp-cell' : '' }}" @if($span > 1 && in_array($key, $merged, true)) rowspan="{{ $span }}" @endif>{{ \App\Support\ReportValue::format($line['values'][$key] ?? null, $column['type']) }}</td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
                <tr class="total">
                    <td></td>
                    @foreach($columns as $key => $column)
                        <td class="{{ $isNumeric($column) ? 'num' : '' }}">
                            @if($loop->first && ! array_key_exists($key, $result['totals']))Grand Total @elseif(array_key_exists($key, $result['totals'])){{ \App\Support\ReportValue::format($result['totals'][$key], $column['type']) }}@endif
                        </td>
                    @endforeach
                </tr>
            </tbody>
        @endif
    </table>

    @if($generatedBy)
        <div class="foot"><span>Generated by {{ $generatedBy }}</span></div>
    @endif
    {{-- Laid out at the width of the page picked: the biggest font that fits with every cell on one line; then
         the long text may wrap; only a table still too wide is made smaller. --}}
    <script>
        (function () {
            var table = document.querySelector('table');
            var room = {{ (float) $pageWidthMm }} * 96 / 25.4 - 4;
            var fits = function () {
                return table.getBoundingClientRect().width <= room;
            };
            table.style.width = room + 'px';
            table.classList.add('one-line');
            var sizes = [11, 10, 9, 8];
            for (var i = 0; i < sizes.length; i++) {
                document.body.style.fontSize = sizes[i] + 'px';
                if (fits()) {
                    return;
                }
            }
            table.classList.remove('one-line');
            if (!fits()) {
                document.body.style.zoom = Math.floor((room / table.getBoundingClientRect().width) * 1000) / 1000;
            }
        })();
    </script>
</body>
</html>
