@php
    $columns = $result['columns'];
    $params = $result['params'];
    $numericTypes = $reportNumericTypes;
    $isNumeric = function ($column) use ($numericTypes) {
        return in_array($column['type'], array_merge($numericTypes, ['percent']), true);
    };
    // Up to four headline totals: the usual key amounts first, then other money columns; zeros skipped.
    $priority = ['net_pay' => 0, 'earned_gross' => 1, 'total_deductions' => 2, 'ctc' => 3, 'total_remittance' => 4, 'total' => 5];
    $headline = collect($result['totals'])
        ->filter(function ($value, $key) use ($columns) {
            return isset($columns[$key]) && $key !== 'row_count' && (float) $value != 0.0;
        })
        ->sortBy(function ($value, $key) use ($columns, $priority) {
            return ($priority[$key] ?? 10) * 2 + ($columns[$key]['type'] === 'money' ? 0 : 1);
        })
        ->take(4);
    $sortKey = $params['sort_by'];
    // Leading employee columns (code, name, department…) stay fixed while the rest scrolls.
    $sticky = [];
    foreach (array_keys($columns) as $key) {
        if (! in_array($key, $reportEmployeeColumns, true)) {
            break;
        }
        $sticky[$key] = count($sticky) + 1;
    }
    $stickyAttr = function ($key) use ($sticky) {
        return isset($sticky[$key]) ? ' data-sticky-col="' . $sticky[$key] . '"' . ($sticky[$key] === count($sticky) ? ' data-sticky-last' : '') : '';
    };
@endphp
<div class="card report-result-card" data-report-loaded>
    <div class="card-header">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <h5 class="mb-1">{{ $result['title'] }}</h5>
                <div class="report-summary-chips">
                    @foreach($result['summary'] as $part)
                        <span class="badge bg-label-secondary">{{ $part }}</span>
                    @endforeach
                </div>
            </div>
            <div class="text-muted small text-end">
                Generated {{ now()->timezone(config('payroll.display_timezone'))->format('d M Y, h:i A') }}
            </div>
        </div>
        <div class="report-stats mt-3">
            <div class="report-stat">
                <span>Records</span>
                <strong>{{ \App\Support\Money::format($result['row_count'], 0) }}</strong>
            </div>
            @foreach($headline as $key => $value)
                <div class="report-stat">
                    <span>{{ $columns[$key]['label'] }}</span>
                    <strong>{{ \App\Support\ReportValue::format($value, $columns[$key]['type']) }}</strong>
                </div>
            @endforeach
        </div>
    </div>

    @foreach($result['formula_errors'] ?? [] as $formulaError)
        <div class="alert alert-warning small mx-3 mb-2 py-2" role="alert" data-report-formula-error><i class="ti ti-alert-triangle me-1"></i>{{ $formulaError }}</div>
    @endforeach

    @if(! $columns)
        <div class="card-body text-center text-muted py-5">Select at least one column in step 3.</div>
    @elseif($result['row_count'] === 0)
        <div class="card-body text-center text-muted py-5">
            <i class="ti ti-database-off report-empty-icon"></i>
            <p class="mb-0 mt-2">No data for these options. Try a different month, remove a condition, or choose "All" employees.</p>
        </div>
    @else
        <div class="table-responsive report-table-wrap table-fixed-height">
            <table class="table table-sm align-middle mb-0 report-table {{ $params['merge_employee'] ? 'is-merged' : 'table-hover' }}" data-report-sticky-table>
                <thead>
                    <tr>
                        <th class="report-sl" data-sticky-col="0">Sr. No.</th>
                        @foreach($columns as $key => $column)
                            @php
                                $active = $sortKey === $key;
                                $icon = $active ? ($params['sort_dir'] === 'asc' ? 'ti-arrow-up' : 'ti-arrow-down') : 'ti-arrows-sort';
                            @endphp
                            <th class="{{ $isNumeric($column) ? 'text-end' : '' }}"{!! $stickyAttr($key) !!} aria-sort="{{ $active ? ($params['sort_dir'] === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <button type="button" class="report-sort {{ $active ? 'is-active' : '' }}" data-report-sort="{{ $key }}" title="Sort by {{ $column['label'] }}">
                                    {{ $column['label'] }} <i class="ti {{ $icon }}"></i>
                                </button>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @php $serial = $result['first_line'] - 1; @endphp
                    @foreach($result['lines'] as $line)
                        @if($line['kind'] === 'group')
                            <tr class="report-group-row">
                                <td colspan="{{ count($columns) + 1 }}">
                                    <i class="ti ti-folder me-1"></i>{{ $line['label'] }}
                                    <span class="badge bg-label-primary ms-1">{{ $line['count'] }}</span>
                                </td>
                            </tr>
                        @elseif($line['kind'] === 'subtotal')
                            <tr class="report-subtotal-row">
                                <td data-sticky-col="0"></td>
                                @foreach($columns as $key => $column)
                                    <td class="{{ $isNumeric($column) ? 'text-end' : '' }}"{!! $stickyAttr($key) !!}>
                                        @if($loop->first)
                                            {{ $line['label'] }}
                                        @elseif(array_key_exists($key, $line['values']))
                                            {{ \App\Support\ReportValue::format($line['values'][$key], $column['type']) }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @else
                            @php
                                $serial = $line['serial'] ?? $serial + 1;
                                $span = $line['span'] ?? null;
                                $merged = $line['merged'] ?? [];
                            @endphp
                            <tr class="{{ $span > 1 ? 'report-employee-first' : '' }} {{ $span === 0 ? 'report-employee-more' : '' }} {{ $params['merge_employee'] ? 'report-shade-' . ($serial % 6) : '' }}">
                                @if($span !== 0)
                                    <td class="report-sl text-muted" data-sticky-col="0" @if($span > 1) rowspan="{{ $span }}" @endif>{{ $serial }}</td>
                                @endif
                                @foreach($columns as $key => $column)
                                    @continue($span === 0 && in_array($key, $merged, true))
                                    @php $value = $line['values'][$key] ?? null; @endphp
                                    <td class="{{ $isNumeric($column) ? 'text-end' : '' }} {{ $column['type'] === 'money' && (float) $value < 0 ? 'text-danger' : '' }} {{ $span > 1 && in_array($key, $merged, true) ? 'report-employee-cell' : '' }}"{!! $stickyAttr($key) !!} @if($span > 1 && in_array($key, $merged, true)) rowspan="{{ $span }}" @endif>
                                        @if($column['type'] === 'yesno' && $value !== null)
                                            <span class="badge bg-label-{{ $value ? 'success' : 'secondary' }}">{{ $value ? 'Yes' : 'No' }}</span>
                                        @elseif(in_array($key, ['salary_status', 'status'], true) && $value)
                                            <span class="badge bg-label-{{ in_array($value, ['Transferred', 'Approved'], true) ? 'success' : (in_array($value, ['Draft', 'Pending'], true) ? 'warning' : 'secondary') }}">{{ $value }}</span>
                                        @else
                                            {{ \App\Support\ReportValue::format($value, $column['type']) }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endif
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="report-total-row">
                        <td data-sticky-col="0"></td>
                        @foreach($columns as $key => $column)
                            <td class="{{ $isNumeric($column) ? 'text-end' : '' }}"{!! $stickyAttr($key) !!}>
                                @if($loop->first && ! array_key_exists($key, $result['totals']))
                                    Grand Total
                                @elseif(array_key_exists($key, $result['totals']))
                                    {{ \App\Support\ReportValue::format($result['totals'][$key], $column['type']) }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
            <small class="text-muted">
                Showing lines {{ $result['first_line'] }}–{{ $result['last_line'] }} of {{ $result['line_count'] }}.
                Totals are for all {{ $result['row_count'] }} records. Downloads include every line.
            </small>
            <div class="d-flex flex-wrap align-items-center gap-3">
                {{-- Same as "Rows per page on screen" in the builder; changing it here shows page 1 again. --}}
                <label class="d-flex align-items-center gap-2 mb-0 small text-muted">
                    Rows per page
                    <select class="form-select form-select-sm" style="width: auto;" data-report-per-page aria-label="Rows per page">
                        @foreach($reportPerPageOptions as $size)
                            <option value="{{ $size }}" @if((int) $result['params']['per_page'] === $size) selected @endif>{{ $size }}</option>
                        @endforeach
                    </select>
                </label>
                @if($result['last_page'] > 1)
                    @include('shared.pager', ['current' => $result['page'], 'last' => $result['last_page'], 'attr' => 'data-report-page', 'label' => 'Report pages'])
                @endif
            </div>
        </div>
    @endif
</div>
