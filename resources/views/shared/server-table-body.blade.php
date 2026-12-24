@php
    $rows = $table['rows'];
    $tableConfig = $table['config'];
    // + 'Added / Changed' column, + Actions.
    $columnCount = count($tableConfig['columns'] ?? []) + 1 + (($tableConfig['features']['actions'] ?? true) ? 1 : 0) + ((($tableConfig['features']['select'] ?? false) && (empty($tableConfig['features']['select_permission']) || $can($tableConfig['features']['select_permission']))) ? 1 : 0);
    // 'body' = rows (inside the table), 'foot' = count and pages (below the table, never scrolls sideways), null = both.
    $part = $part ?? null;
@endphp
@if($part !== 'foot')
<tbody data-st-body>
    @if($rows->isEmpty())
        <tr>
            <td colspan="{{ $columnCount }}" class="text-center text-muted py-5">
                {{ $table['state']['search'] !== '' || array_filter($table['state']['filters']) || ! empty($table['state']['extra']) ? 'Nothing matches this search or filter.' : 'No records yet.' }}
            </td>
        </tr>
    @else
        @include($table['rowsView'], array_merge($table['viewData'], ['rows' => $rows->items(), 'firstSerial' => $rows->firstItem() ?? 1, 'tableConfig' => $tableConfig]))
    @endif
</tbody>
@endif
@if($part !== 'body')
<div data-st-foot class="server-table-foot" data-total="{{ $rows->total() }}">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <small class="text-muted">Showing {{ $rows->firstItem() ?: 0 }} to {{ $rows->lastItem() ?: 0 }} of {{ $rows->total() }}</small>
                @if($rows->lastPage() > 1)
                    @include('shared.pager', ['current' => $rows->currentPage(), 'last' => $rows->lastPage(), 'attr' => 'data-st-page', 'nextAttr' => 'data-st-next'])
                @endif
            </div>
</div>
@endif
