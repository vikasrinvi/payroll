@php
    $allCount = $counts->sum();
@endphp

<div class="mb-4 d-flex flex-wrap justify-content-between align-items-start gap-3">
    <div>
        <h4 class="mb-1"><span class="text-muted fw-light">Admin /</span> Activity Log @include('shared.page-help', ['key' => 'activity_log'])</h4>
        <p class="text-muted mb-0">Everything that was added, changed or removed — who did it, when, and what it was before and after. Also salary runs, transfers, payslips, reports and logins.</p>
    </div>
</div>

<div class="card activity-log-card" data-activity-log data-url="{{ route('activity-log.index') }}">
    <div class="card-header">
        <div class="activity-log-tabs" role="tablist" aria-label="Modules">
            <button type="button" role="tab" class="btn activity-tab {{ $filters['module'] === '' ? 'is-active' : '' }}" data-log-tab="" aria-selected="{{ $filters['module'] === '' ? 'true' : 'false' }}">
                <i class="ti ti-list"></i> {{ __('activity.all') }}
                <span class="activity-tab-count" data-log-count="">{{ number_format($allCount) }}</span>
            </button>
            @foreach($modules as $key => $label)
                {{-- Only sections with something recorded (and the one picked), so the row stays short. --}}
                @continue(($counts[$key] ?? 0) === 0 && $filters['module'] !== $key)
                <button type="button" role="tab" class="btn activity-tab {{ $filters['module'] === $key ? 'is-active' : '' }}" data-log-tab="{{ $key }}" aria-selected="{{ $filters['module'] === $key ? 'true' : 'false' }}">
                    <i class="ti {{ $icons[$key] ?? 'ti-point' }}"></i> {{ $label }}
                    <span class="activity-tab-count" data-log-count="{{ $key }}">{{ number_format($counts[$key] ?? 0) }}</span>
                </button>
            @endforeach
        </div>

        <form method="GET" action="{{ route('activity-log.index') }}" class="row g-2 align-items-end pt-3 filter-bar" id="logFilters" data-log-filters onsubmit="return false;">
            <input type="hidden" name="module" value="{{ $filters['module'] }}">
            <input type="hidden" name="page" value="1">
            <div class="col-md-3">
                <label class="form-label small mb-1" for="logSearch">Search</label>
                <input type="search" id="logSearch" name="search" value="{{ $filters['search'] }}" class="form-control form-control-sm" placeholder="Employee, record, value…" autocomplete="off">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="logUser">Done by</label>
                <select id="logUser" name="user[]" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="Everyone">
                    @foreach($users as $id => $name)
                        <option value="{{ $id }}" {{ in_array((int) $id, $filters['user'], true) ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="logAction">What</label>
                <select id="logAction" name="action[]" class="form-select form-select-sm js-multi-filter" multiple data-placeholder="Everything">
                    @foreach($actions as $key => $label)
                        <option value="{{ $key }}" {{ in_array($key, $filters['action'], true) ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="logFrom">From</label>
                <input type="date" id="logFrom" name="from" value="{{ $filters['from'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small mb-1" for="logTo">To</label>
                <input type="date" id="logTo" name="to" value="{{ $filters['to'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="button" class="btn btn-sm btn-primary flex-fill" data-log-refresh title="Load the latest entries">
                    <i class="ti ti-refresh me-1"></i> Refresh
                </button>
                <button type="button" class="btn btn-sm btn-label-secondary flex-fill" data-log-clear title="Clear search and filters" {{ $hasFilters ? '' : 'disabled' }}>
                    <i class="ti ti-filter-off me-1"></i> Clear
                </button>
            </div>
        </form>
    </div>

    <div class="activity-log-body" data-log-body>
        @include('activity-log.partials.table')
    </div>
</div>
