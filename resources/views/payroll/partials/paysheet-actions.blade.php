{{--
    Paysheet actions: Columns (each column, and each line of a stacked one), page for Print / PDF, Download
    (PDF, Excel as the sheet, Excel one value per column, CSV; a run also has its bank and PF ECR files) and Print.
    Used by the payroll run's paysheet and by Payroll Reports → Salary Register shown as a paysheet.
    Needs $groups and $menuLabel; $bankFile / $ecrFile / $run / $money only for a run.
--}}
<div class="paysheet-toolbar-actions">
    <div class="dropdown">
        <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
            <i class="ti ti-columns me-1"></i> Columns
        </button>
        <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 18rem; max-height: 60vh; overflow-y: auto;">
            {{-- Paysheet columns, then add-ons; a column of several lines (e.g. Basic / DA / Other Allow.) has a
                 tick per line under it, so one line can be hidden (screen, Print and Download alike). --}}
            @foreach(['Paysheet columns' => true, 'Add-on columns' => false] as $menuTitle => $menuShown)
                @if(! $menuShown)<div class="dropdown-divider"></div>@endif
                <div class="small text-muted px-2 pb-1">{{ $menuTitle }}</div>
                @foreach($groups as $key => $group)
                    @continue($group[1] !== $menuShown)
                    <label class="dropdown-item d-flex align-items-center gap-2 py-1 mb-0 text-wrap">
                        <input type="checkbox" class="form-check-input mt-0 flex-shrink-0" data-col-toggle="{{ $key }}" @if($group[1]) checked @endif> <span>{{ $menuLabel($group[0]) }}</span>
                    </label>
                    @if(\App\Support\PaysheetColumns::hasLines($group))
                        <div class="paysheet-line-toggles" data-line-toggles="{{ $key }}">
                            @foreach($group[0] as $lineIndex => $lineHeading)
                                <label class="dropdown-item d-flex align-items-center gap-2 py-0 mb-0 small">
                                    <input type="checkbox" class="form-check-input mt-0 flex-shrink-0" data-line-toggle="{{ $key }}:{{ $lineIndex }}" checked> <span>{{ $lineHeading }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            @endforeach
            <div class="dropdown-divider"></div>
            <button type="button" class="btn btn-sm btn-link w-100" data-col-reset>Paysheet columns only</button>
        </div>
    </div>
    {{-- Page for Print and PDF (remembered in this browser); A4 landscape by default. --}}
    <div class="dropdown">
        <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Page size for Print and PDF">
            <i class="ti ti-file me-1"></i> <span data-print-page-label>A4 · Landscape</span>
        </button>
        <div class="dropdown-menu dropdown-menu-end p-3" style="min-width: 15rem;">
            <div class="small text-muted mb-2">Page for Print and PDF</div>
            <label class="form-label small mb-1">Size</label>
            <select class="form-select form-select-sm mb-2" data-print-paper aria-label="Page size">
                @foreach(config('payroll.payslip_print.papers') as $paperKey => $paper)
                    <option value="{{ $paperKey }}" data-width="{{ $paper['width'] }}" data-height="{{ $paper['height'] }}" @if($paperKey === 'a4') selected @endif>{{ $paper['label'] }}</option>
                @endforeach
            </select>
            <label class="form-label small mb-1">Orientation</label>
            <select class="form-select form-select-sm" data-print-orientation aria-label="Orientation">
                <option value="landscape" selected>Landscape</option>
                <option value="portrait">Portrait</option>
            </select>
        </div>
    </div>
    <div class="dropdown">
        <button type="button" class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="ti ti-download me-1"></i> Download
        </button>
        <div class="dropdown-menu dropdown-menu-end" style="min-width: 17rem;">
            <button type="button" class="dropdown-item" data-col-download="pdf"><i class="ti ti-pdf me-2 text-danger"></i> PDF</button>
            {{-- Excel: as the sheet, or one value per column (both with the merged title on top); CSV: data only. --}}
            <button type="button" class="dropdown-item" data-col-download="xlsx"><i class="ti ti-file-spreadsheet me-2 text-success"></i> Excel (same as the sheet)</button>
            <button type="button" class="dropdown-item" data-col-download="xlsx_flat"><i class="ti ti-table me-2 text-success"></i> Excel (one value per column)</button>
            <button type="button" class="dropdown-item" data-col-download="csv"><i class="ti ti-file-text me-2 text-secondary"></i> CSV (data only)</button>
            @isset($bankFile)
                <div class="dropdown-divider"></div>
                @foreach([
                    ['file' => $bankFile, 'count' => count($bankFile['rows']), 'url' => route('payroll.runs.bank-file', $run), 'icon' => 'ti-building-bank text-primary', 'label' => 'Bank transfer file (Excel)', 'unit' => 'employee(s)', 'total' => $bankFile['total'], 'missing' => 'without account no. / IFSC'],
                    ['file' => $ecrFile, 'count' => count($ecrFile['lines']), 'url' => route('payroll.runs.ecr', $run), 'icon' => 'ti-file-text text-info', 'label' => 'PF ECR file (EPFO)', 'unit' => 'PF member(s)', 'total' => null, 'missing' => 'without UAN'],
                ] as $export)
                    @if($export['count'] > 0)
                        <a href="{{ $export['url'] }}" class="dropdown-item text-wrap" style="max-width: 20rem;">
                    @else
                        <span class="dropdown-item text-wrap disabled" style="max-width: 20rem;">
                    @endif
                        <i class="ti {{ $export['icon'] }} me-2"></i>{{ $export['label'] }}
                        <span class="d-block small text-muted ms-4">
                            {{ $export['count'] }} {{ $export['unit'] }}@if($export['total'] !== null) · {{ $money($export['total']) }}@endif
                            @if($export['file']['drafts'] > 0)<span class="d-block text-warning">{{ $export['file']['drafts'] }} not transferred yet — amounts may change</span>@endif
                            @if($export['file']['skipped'])<span class="d-block text-danger" title="{{ implode(', ', $export['file']['skipped']) }}">{{ count($export['file']['skipped']) }} left out: {{ $export['missing'] }}</span>@endif
                        </span>
                    @if($export['count'] > 0)</a>@else</span>@endif
                    @if($loop->first && $export['count'] > 0)
                        <a href="{{ route('payroll.runs.bank-file', [$run, 'format' => 'csv']) }}" class="dropdown-item small text-muted ps-5 py-1">Same file as CSV</a>
                    @endif
                @endforeach
            @endisset
        </div>
    </div>
    <button type="button" class="btn btn-sm btn-primary" data-print-table><i class="ti ti-printer me-1"></i> Print</button>
</div>
