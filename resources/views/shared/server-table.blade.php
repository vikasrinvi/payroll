{{--
    Server-side list: search, filters, sorting and paging run in the database.
    $table comes from App\Tables\TableRegistry::render().
--}}
@php
    $config = $table['config'];
    $state = $table['state'];
    $features = $config['features'] ?? [];
    $hasActions = $features['actions'] ?? true;
    $columns = $config['columns'] ?? [];
    // Tick rows to act on several at once (the rows partial draws the box of each row).
    $selectable = ($features['select'] ?? false) && (empty($features['select_permission']) || $can($features['select_permission']));
@endphp
<div class="card server-table-card" data-server-table="{{ $table['key'] }}"
     data-url="{{ route('tables.rows', $table['key']) }}"
     data-export-url="{{ route('tables.export', $table['key']) }}"
     data-state="{{ $table['query'] }}">
    <div class="card-header">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h5 class="mb-0">{{ $config['title'] ?? '' }}</h5>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-label-primary" data-st-export title="Download every matching record as CSV (opens in Excel)">
                    <i class="ti ti-file-spreadsheet me-1"></i> Download CSV
                </button>
                {{-- Extra buttons of the page (a partial), next to Add. --}}
                @if(! empty($headerButtons))
                    @include($headerButtons)
                @endif
                @if(($features['add'] ?? false) && ! empty($config['modal_id']))
                    <button type="button" class="btn btn-sm btn-primary" data-st-add data-modal-id="{{ $config['modal_id'] }}" data-title="{{ $config['add_title'] ?? '' }}">
                        <i class="ti ti-plus me-1"></i> {{ $config['add_title'] ?? 'Add' }}
                    </button>
                @endif
            </div>
        </div>
        <form class="row g-2 align-items-end filter-bar" data-st-form onsubmit="return false;">
            <input type="hidden" name="sort" value="{{ $state['sort'] }}">
            <input type="hidden" name="dir" value="{{ $state['dir'] }}">
            <input type="hidden" name="page" value="{{ $state['page'] }}">
            <div class="col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="ti ti-search"></i></span>
                    <input type="search" name="search" value="{{ $state['search'] }}" class="form-control" placeholder="Search…" aria-label="Search {{ $config['title'] ?? '' }}" autocomplete="off">
                </div>
            </div>
            @foreach($table['filters'] as $name => $filter)
                <div class="col-6 col-md-2">
                    {{-- Several options can be picked; none picked = all (the empty value says so, past a default). --}}
                    <input type="hidden" name="f_{{ $name }}[]" value="">
                    <select name="f_{{ $name }}[]" class="form-select form-select-sm js-multi-filter" multiple
                        data-placeholder="All {{ strtolower($filter['label']) }}" aria-label="{{ $filter['label'] }}">
                        @foreach($filter['options'] as $value => $label)
                            <option value="{{ $value }}" {{ in_array((string) $value, $state['filters'][$name], true) ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            @foreach($table['extraFields'] ?? [] as $groupKey => $group)
                @php
                    [$fromName, $toName] = array_keys($group['fields']);
                    [$fromHint, $toHint] = array_values($group['fields']);
                @endphp
                <div class="col-6 col-md-auto">
                    <label class="form-label small mb-1" for="st-{{ $table['key'] }}-{{ $fromName }}">{{ $group['label'] }}</label>
                    @if(($group['type'] ?? 'range') === 'month_range')
                        {{-- One calendar: click the first month, then the last (public/js/month-range.js). --}}
                        <div class="month-range" data-month-range>
                            <button type="button" class="form-select form-select-sm text-start month-range-toggle" id="st-{{ $table['key'] }}-{{ $fromName }}" data-mr-toggle aria-haspopup="true" aria-expanded="false">
                                <span data-mr-text>All months</span>
                            </button>
                            <input type="hidden" name="{{ $fromName }}" value="{{ $state['extra'][$fromName] ?? '' }}" data-st-extra data-mr-from>
                            <input type="hidden" name="{{ $toName }}" value="{{ $state['extra'][$toName] ?? '' }}" data-st-extra data-mr-to>
                        </div>
                    @else
                        <div class="input-group input-group-sm server-table-range">
                            <input type="text" name="{{ $fromName }}" id="st-{{ $table['key'] }}-{{ $fromName }}" value="{{ $state['extra'][$fromName] ?? '' }}" class="form-control"
                                placeholder="{{ $fromHint }}" aria-label="{{ $group['label'] }} {{ strtolower($fromHint) }}" data-st-extra autocomplete="off">
                            <span class="input-group-text">to</span>
                            <input type="text" name="{{ $toName }}" value="{{ $state['extra'][$toName] ?? '' }}" class="form-control"
                                placeholder="{{ $toHint }}" aria-label="{{ $group['label'] }} {{ strtolower($toHint) }}" data-st-extra autocomplete="off">
                        </div>
                    @endif
                </div>
            @endforeach
            <div class="col-6 col-md-auto ms-md-auto d-flex gap-2 align-items-center">
                <select name="per_page" class="form-select form-select-sm w-auto" aria-label="Rows per page">
                    @foreach($table['perPageOptions'] as $size)
                        <option value="{{ $size }}" {{ $state['per_page'] === $size ? 'selected' : '' }}>{{ $size }} rows</option>
                    @endforeach
                </select>
                <button type="button" class="btn btn-sm btn-label-secondary" data-st-reset title="Clear search and filters">Clear</button>
            </div>
        </form>
    </div>
    <div class="table-responsive server-table-wrap table-fixed-height">
        <table class="table table-hover align-middle mb-0 server-table">
            <thead>
                <tr>
                    @if($selectable)
                        <th class="server-table-select"><input type="checkbox" class="form-check-input" data-st-select-all title="Tick every row on this page" aria-label="Tick every row on this page"></th>
                    @endif
                    @foreach($columns as $column)
                        @php
                            $sortable = in_array($column['key'], $table['sortable'], true);
                            $active = $state['sort'] === $column['key'];
                        @endphp
                        <th aria-sort="{{ $active ? ($state['dir'] === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                            @if($sortable)
                                <button type="button" class="salary-sort-button {{ $active ? 'is-active' : '' }}" data-st-sort="{{ $column['key'] }}">
                                    {{ $column['label'] }} <i class="ti {{ $active ? ($state['dir'] === 'asc' ? 'ti-arrow-up' : 'ti-arrow-down') : 'ti-arrows-sort' }}"></i>
                                </button>
                            @else
                                {{ $column['label'] }}
                            @endif
                        </th>
                    @endforeach
                    <th>Added / Changed</th>
                    @if($hasActions)
                        <th>Actions</th>
                    @endif
                </tr>
            </thead>
            @include('shared.server-table-body', ['table' => $table, 'part' => 'body'])
        </table>
    </div>
    {{-- Count and pages stay under the table and do not scroll sideways with it. --}}
    <div data-st-foot-slot>
        @include('shared.server-table-body', ['table' => $table, 'part' => 'foot'])
    </div>
</div>
