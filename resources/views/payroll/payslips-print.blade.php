{{--
    Payslips for print: $slips (PayrollEmployee rows), $perPage on one sheet, $paper (width / height in mm), $orientation,
    $showDetails (Other / Other Expense opened into their heads).
    The slips are set in the grid (columns x rows) that makes them biggest on this paper, each shrunk
    to fit its cell; dashed lines show where to cut.
--}}
@php
    $landscape = $orientation === 'landscape';
    $width = $landscape ? $paper['height'] : $paper['width'];
    $height = $landscape ? $paper['width'] : $paper['height'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslips</title>
    @include('payroll.partials.payslip-pdf-styles')
    <style>
        @page { size: {{ $width }}mm {{ $height }}mm; margin: 0; }
        .sheet {
            display: grid;
            height: {{ $height }}mm;
            overflow: hidden;
            padding: 0 8mm 4mm;
            page-break-after: always;
            width: {{ $width }}mm;
        }
        .sheet:last-child { page-break-after: auto; }
        .slot { min-height: 0; min-width: 0; overflow: hidden; padding: 3mm 3mm 3mm; }
        .slot.cut-right { border-right: 1px dashed #999; }
        .slot.cut-below { border-bottom: 1px dashed #999; }
        .slot-inner .keka-payslip { max-width: none; }
    </style>
</head>
<body>
    @foreach($slips->chunk($perPage) as $sheet)
        <div class="sheet">
            @foreach($sheet as $slip)
                <div class="slot"><div class="slot-inner">
                    @include('payroll.partials.payslip', ['payrollEmployee' => $slip, 'showActions' => false, 'payslipLogoUrl' => $payslipLogoUrl, 'showDetails' => $showDetails ?? false])
                </div></div>
            @endforeach
            {{-- Keep each slip the same size on the last sheet. --}}
            @for($i = $sheet->count(); $i < $perPage; $i++)
                <div class="slot slot-empty"></div>
            @endfor
        </div>
    @endforeach
    <script>
        // Each slip keeps its normal layout (at least the width of a portrait A4 page) and is shrunk as a whole,
        // so a narrow cell never squeezes the text. Wider than that is allowed when it saves height.
        var DESIGN_WIDTH = 194 * 96 / 25.4; // 194 mm: A4 width less the page margins
        var PER_PAGE = {{ (int) $perPage }};
        var sheets = document.querySelectorAll('.sheet');
        var inners = document.querySelectorAll('.slot-inner');

        // Tallest slip at the normal width.
        var tallest = 1;
        inners.forEach(function (inner) {
            inner.style.width = DESIGN_WIDTH + 'px';
            tallest = Math.max(tallest, inner.scrollHeight);
        });

        // Columns x rows giving the biggest slips on this paper (fewer columns when equal).
        var first = sheets[0];
        if (first) {
            var sheetStyle = getComputedStyle(first);
            var pageWidth = first.clientWidth - parseFloat(sheetStyle.paddingLeft) - parseFloat(sheetStyle.paddingRight);
            var pageHeight = first.clientHeight - parseFloat(sheetStyle.paddingTop) - parseFloat(sheetStyle.paddingBottom);
            var pad = 6 * 96 / 25.4; // the cell's own padding
            var best = { cols: 1, rows: PER_PAGE, zoom: 0 };
            for (var cols = 1; cols <= PER_PAGE; cols++) {
                var rows = Math.ceil(PER_PAGE / cols);
                var zoom = Math.min(1, (pageWidth / cols - pad) / DESIGN_WIDTH, (pageHeight / rows - pad) / tallest);
                if (zoom > best.zoom + 0.01) {
                    best = { cols: cols, rows: rows, zoom: zoom };
                }
            }
            sheets.forEach(function (sheet) {
                sheet.style.gridTemplateColumns = 'repeat(' + best.cols + ', minmax(0, 1fr))';
                sheet.style.gridTemplateRows = 'repeat(' + best.rows + ', minmax(0, 1fr))';
                sheet.querySelectorAll('.slot').forEach(function (slot, index) {
                    var col = index % best.cols;
                    var row = Math.floor(index / best.cols);
                    slot.classList.toggle('cut-right', col < best.cols - 1);
                    slot.classList.toggle('cut-below', row < best.rows - 1);
                });
            });
        }

        // Shrink each slip into its cell.
        inners.forEach(function (inner) {
            var slot = inner.parentNode;
            var style = getComputedStyle(slot);
            var room = slot.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
            var across = slot.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            var width = Math.max(DESIGN_WIDTH, across);
            var zoom = 1;
            for (var i = 0; i < 8; i++) {
                inner.style.zoom = 1;
                inner.style.width = width + 'px';
                zoom = Math.min(1, across / width, room / inner.scrollHeight);
                var next = Math.max(DESIGN_WIDTH, across / zoom);
                if (Math.abs(next - width) < 1) {
                    break;
                }
                width = next;
            }
            inner.style.width = width + 'px';
            inner.style.zoom = zoom;
        });
    </script>
</body>
</html>
