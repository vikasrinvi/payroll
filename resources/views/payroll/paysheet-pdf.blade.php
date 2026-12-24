{{--
    Paysheet PDF (Download → PDF in the payroll run view): the same layout as its Print —
    title on top of every page, the chosen columns, totals once at the end, page number on top.
--}}
@php
    // As big as fits an A4 landscape page; Legal set closer, so more employees come on a page.
    $dense = \Illuminate\Support\Str::startsWith($pageSize ?? '', 'legal');
    $fontSize = count($keys) > 24 ? 8 : ($dense ? 9 : 11);
@endphp
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $sheetTitle ?? 'Paysheet ' . $monthLabel }}</title>
    <style>
        @page { size: {{ $pageSize ?? 'A4 landscape' }}; margin: 10mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: {{ $fontSize }}px; color: #222; margin: 0; }
        table { width: 100%; border-collapse: collapse; margin-left: auto; margin-right: auto; }
        th, td { border: 1px solid #999; padding: 3px 5px; vertical-align: top; white-space: nowrap; }
        thead { display: table-header-group; }
        thead th { background: #f1f1f1; text-align: left; }
        tr { page-break-inside: avoid; }
        .text-end { text-align: right !important; }
        .text-muted { color: #666; }
        .paysheet-stack > div { white-space: nowrap; line-height: 1.25; }
        th.paysheet-stack { font-weight: 700; }
        th.paysheet-band { font-weight: 800; letter-spacing: 1px; text-transform: uppercase; text-align: center; }
        td[data-col="employee"], td[data-col="other"] { white-space: normal; }
        /* Columns share the width by their contents; Remark stays narrow. (A), (B), (A-B) centred. */
        [data-col="sign"] { width: 48px; }
        /* The headings as one block at the right, (A)… centred under the words above it. */
        .paysheet-lines.has-mark { display: inline-block; text-align: right; }
        .paysheet-mark { text-align: center; }
        td.paysheet-stack { color: #111; }
        .paysheet-sign { min-width: 48px; height: 26px; }
        .paysheet-title th { background: #fff; border: 0; padding-bottom: 4px; text-align: center; }
        .print-total td { font-weight: 700; background: #f7f7f7; }
        @if($dense)
            th, td { padding: 2px 4px; }
            .paysheet-stack > div { line-height: 1.12; }
            .paysheet-title th { padding-bottom: 4px; }
        @endif
    </style>
</head>
<body>
<table>
    <thead>
        <tr class="paysheet-title">
            <th colspan="{{ count($keys) }}">
                <div style="font-size:22px; font-weight:800; letter-spacing:2px; line-height:1.25;">{{ \App\Support\CompanyName::html($company, \App\Support\CompanyName::CASE_UPPER) }}</div>
                <div style="font-size:15px; font-weight:bold; letter-spacing:2px; margin-top:3px;">{{ $sheetHeading ?? 'EMPLOYEE PAYSHEET FOR THE MONTH ' . strtoupper($monthLabel) }}</div>
                <div style="font-weight:normal; display:flex; justify-content:space-between; margin-top:3px;">
                    <span></span>
                    <span>Printed On: {{ strtoupper($printedOn->format('d-M-y H:i:s')) }} <b data-page-number style="margin-left:14px;"></b></span>
                </div>
            </th>
        </tr>
        {{-- A band heading (Earnings…) over its columns; the other headings take both rows. --}}
        @php $bands = \App\Support\PaysheetColumns::bands($keys); @endphp
        <tr>
            @foreach($bands as [$bandLabel, $bandKeys])
                @if($bandLabel === '')
                    @foreach($bandKeys as $key)
                        <th rowspan="2" data-col="{{ $key }}" class="paysheet-stack {{ $groups[$key][2] ? 'text-end' : '' }}">
                            <div class="paysheet-lines {{ collect($groups[$key][0])->contains([\App\Support\PaysheetColumns::class, 'isMark']) ? 'has-mark' : '' }}">@foreach($groups[$key][0] as $heading)<div @if(\App\Support\PaysheetColumns::isMark($heading)) class="paysheet-mark" @endif>{{ $heading }}</div>@endforeach</div>
                        </th>
                    @endforeach
                @else
                    <th colspan="{{ count($bandKeys) }}" class="paysheet-band" style="text-align:center;">{{ $bandLabel }}</th>
                @endif
            @endforeach
        </tr>
        <tr>
            @foreach($bands as [$bandLabel, $bandKeys])
                @if($bandLabel !== '')
                    @foreach($bandKeys as $key)
                        <th data-col="{{ $key }}" class="paysheet-stack {{ $groups[$key][2] ? 'text-end' : '' }}">
                            <div class="paysheet-lines {{ collect($groups[$key][0])->contains([\App\Support\PaysheetColumns::class, 'isMark']) ? 'has-mark' : '' }}">@foreach($groups[$key][0] as $heading)<div @if(\App\Support\PaysheetColumns::isMark($heading)) class="paysheet-mark" @endif>{{ $heading }}</div>@endforeach</div>
                        </th>
                    @endforeach
                @endif
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($sheet->values() as $index => $line)
            <tr>
                @foreach($keys as $key)
                    <td data-col="{{ $key }}" class="paysheet-stack {{ $groups[$key][2] ? 'text-end' : '' }} {{ $key === 'sign' ? 'paysheet-sign' : '' }}">
                        @foreach($groups[$key][3]($line, $index) as $text)<div>{{ $text === '' ? ' ' : $text }}</div>@endforeach
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($keys) }}" style="text-align:center;">No salary in this run.</td></tr>
        @endforelse
        @if($sheet->isNotEmpty())
            <tr class="print-total">
                @foreach($keys as $key)
                    <td class="paysheet-stack {{ $groups[$key][2] ? 'text-end' : '' }}">
                        @if($key === 'employee')
                            <div>{{ \App\Support\PaysheetColumns::totalLabel($sheet) }}</div>
                        @elseif($groups[$key][4])
                            @foreach($groups[$key][4] as $text)<div>{{ $text === '' ? ' ' : $text }}</div>@endforeach
                        @endif
                    </td>
                @endforeach
            </tr>
        @endif
    </tbody>
</table>
{{-- A table wider than the page is made smaller to fit its width (nothing cut at the right, e.g. Remark),
     and its rows are put one table per page, each with the whole heading (js/paged-table.js). --}}
<script>{!! file_get_contents(public_path('js/paged-table.js')) !!}</script>
<script>
    (function () {
        // The page less the 10 mm margin on each side.
        window.fitPaysheetToPage(document, document.querySelector('table'), {{ (float) ($pageWidthMm ?? 277) }} * 96 / 25.4, {{ (float) ($pageHeightMm ?? 190) }} * 96 / 25.4);
    })();
</script>
</body>
</html>
