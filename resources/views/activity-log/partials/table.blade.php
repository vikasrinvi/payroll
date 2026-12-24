@php
    $badge = [
        'created' => 'success', 'updated' => 'warning', 'deleted' => 'danger',
        'generated' => 'info', 'recalculated' => 'info', 'adjusted' => 'warning', 'transferred' => 'primary', 'payslip' => 'secondary',
        'report_run' => 'info', 'report_export' => 'primary', 'report_saved' => 'success', 'report_deleted' => 'danger',
        'login' => 'success', 'logout' => 'secondary', 'login_failed' => 'danger', 'roles' => 'warning', 'permissions' => 'warning',
    ];
    $metaLabel = function ($key) {
        return ucfirst(str_replace('_', ' ', $key));
    };
    // A value as shown: empty as "—", a colour code with a little swatch of that colour.
    $showValue = function ($value) {
        $value = (string) $value;
        if ($value === '') {
            return '—';
        }
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return new \Illuminate\Support\HtmlString('<span class="activity-swatch" style="background:' . $value . '"></span>' . e($value));
        }

        return $value;
    };
    // Extra details in plain words: true / false as Yes / No, lists one after the other.
    $metaValue = function ($value) {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return is_array($value) ? implode(', ', array_map(function ($item) { return is_scalar($item) ? (string) $item : json_encode($item); }, $value)) : (string) $value;
    };
@endphp
<div class="table-responsive table-fixed-height">
    <table class="table align-middle mb-0 activity-log-table">
        <thead>
            <tr>
                <th style="width: 9rem">When</th>
                <th style="width: 45%">What happened</th>
                <th>What changed</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
                @php
                    $changes = $log->changes ?: [];
                    $meta = $log->meta ?: [];
                    $at = $log->created_at->copy()->timezone(config('payroll.display_timezone'));
                    $removed = $log->action === 'deleted';
                    $added = $log->action === 'created';
                @endphp
                <tr>
                    <td class="text-nowrap align-top">
                        <div class="fw-medium">{{ $at->format('d M Y') }}</div>
                        <div class="small text-muted" @if($log->ip_address) title="From computer {{ $log->ip_address }}" @endif>{{ $at->format('h:i A') }}</div>
                    </td>
                    <td class="align-top">
                        {{-- One plain sentence: who did what to whom (App\Support\ActivityLogSentence). --}}
                        <div class="activity-sentence">{{ \App\Support\ActivityLogSentence::for($log) }}</div>
                        <span class="badge bg-label-{{ $badge[$log->action] ?? 'secondary' }} mt-1">{{ __('activity.actions.' . $log->action) }}</span>
                        <span class="badge bg-label-secondary mt-1">{{ $modules[$log->module] ?? $log->module }}</span>
                    </td>
                    <td class="align-top">
                        @if($changes)
                            {{-- What it was and what it is now, side by side. --}}
                            {{-- Fixed widths: What / Was / Now sit in the same place on every row. --}}
                            <table class="table table-sm table-borderless mb-0 activity-change-table">
                                <colgroup>
                                    <col style="width: {{ $added || $removed ? '45%' : '36%' }}">
                                    @unless($added)<col style="width: {{ $removed ? '55%' : '32%' }}">@endunless
                                    @unless($removed)<col style="width: {{ $added ? '55%' : '32%' }}">@endunless
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>{{ __('activity.what') }}</th>
                                        @unless($added)<th>{{ __('activity.was') }}</th>@endunless
                                        @unless($removed)<th>{{ __('activity.now') }}</th>@endunless
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($changes as $field => $pair)
                                        <tr @if($loop->index >= 6) class="d-none" data-more-change @endif>
                                            <td class="text-muted">{{ $field }}</td>
                                            @unless($added)<td class="activity-was">{{ $showValue($pair[0] ?? '') }}</td>@endunless
                                            @unless($removed)<td class="activity-now">{{ $showValue($pair[1] ?? '') }}</td>@endunless
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if(count($changes) > 6)
                                <button type="button" class="btn btn-link btn-sm p-0 js-activity-more">Show all {{ count($changes) }} changes</button>
                            @endif
                        @endif
                        @if($meta)
                            <ul class="activity-meta list-unstyled small mb-0 {{ $changes ? 'mt-2' : '' }}">
                                @foreach($meta as $key => $value)
                                    <li><span class="text-muted">{{ $metaLabel($key) }}:</span> {{ $metaValue($value) }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if(! $changes && ! $meta)
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="text-center text-muted py-5">
                        <i class="ti ti-history fs-2 d-block mb-1"></i>
                        Nothing recorded {{ $filters['module'] !== '' ? 'in ' . ($modules[$filters['module']] ?? '') : '' }} for these filters yet.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
    <small class="text-muted">
        Showing {{ $logs->firstItem() ?: 0 }}–{{ $logs->lastItem() ?: 0 }} of {{ number_format($logs->total()) }}
        · updated {{ now()->timezone(config('payroll.display_timezone'))->format('h:i:s A') }}
    </small>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <select name="per_page" form="logFilters" class="form-select form-select-sm w-auto" data-log-per-page aria-label="Rows per page">
            @foreach(\App\Support\PerPage::OPTIONS as $size)
                <option value="{{ $size }}" {{ $filters['per_page'] === $size ? 'selected' : '' }}>{{ $size }} rows</option>
            @endforeach
        </select>
        <div data-log-pages>{{ $logs->onEachSide(1)->links() }}</div>
    </div>
</div>
