{{-- Admin → About Software (App\Http\Controllers\AboutController, texts in resources/lang/en/about.php). --}}
@php
    $about = __('about');
    $factValue = function ($value) use ($modules, $latest, $first) {
        return strtr($value, [
            ':modules' => (string) $modules->count(),
            ':first' => $first ? $first['date'] : '-',
            ':latest' => $latest ? $latest['date'] . ' (v' . $latest['version'] . ')' : '-',
        ]);
    };
    $kinds = $about['change_kinds'];
    $kindCounts = function (array $release) {
        return collect($release['changes'])->countBy(function ($change) {
            return $change[0];
        });
    };
    // Modules grouped as in the menu ("1. Setup → Employees" → "1. Setup").
    $groups = $modules->groupBy(function ($module) {
        return \Illuminate\Support\Str::before($module['menu'], ' →');
    });
@endphp
<div class="about-page">
    {{-- What it is --}}
    <div class="card about-hero mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="about-logo"><i class="ti ti-cash-banknote"></i></div>
                    <div>
                        <div class="about-eyebrow">{{ $about['title'] }}</div>
                        <h3 class="about-product mb-0">{{ $about['product'] }}</h3>
                        <div class="about-tagline">{{ $about['tagline'] }}</div>
                    </div>
                </div>
                <a href="#about-tab-releases" class="about-version-box" data-about-tab="releases">
                    <span class="about-version">v{{ $latest['version'] ?? '-' }}</span>
                    <span class="about-version-note">{{ $latest ? __('about.version_note', ['date' => $latest['date']]) : $about['version_note_pending'] }}</span>
                </a>
            </div>
            <p class="about-overview mt-3 mb-4">{{ $about['overview'] }}</p>
            <div class="row g-3">
                @foreach($about['facts'] as $fact)
                    <div class="col-6 col-xl-3">
                        <div class="about-fact">
                            <span class="about-fact-icon"><i class="{{ $fact['icon'] }}"></i></span>
                            <div class="min-w-0">
                                <div class="about-fact-label">{{ $fact['label'] }}</div>
                                <div class="about-fact-value">{{ $factValue($fact['value']) }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- One part at a time (public/js/about.js remembers the open tab and module) --}}
    <ul class="nav nav-pills about-tabs mb-4" role="tablist">
        <li class="nav-item"><button type="button" class="nav-link active" data-bs-toggle="pill" data-bs-target="#about-tab-modules" data-about-tab-name="modules"><i class="ti ti-layout-grid me-1"></i>{{ $about['modules_title'] }} <span class="badge rounded-pill bg-label-primary ms-1">{{ $modules->count() }}</span></button></li>
        <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="pill" data-bs-target="#about-tab-flow" data-about-tab-name="flow"><i class="ti ti-route me-1"></i>{{ $about['tab_flow'] }}</button></li>
        <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="pill" data-bs-target="#about-tab-concepts" data-about-tab-name="concepts"><i class="ti ti-bulb me-1"></i>{{ $about['concepts_title'] }}</button></li>
        <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="pill" data-bs-target="#about-tab-releases" data-about-tab-name="releases"><i class="ti ti-rocket me-1"></i>{{ $about['tab_releases'] }} <span class="badge rounded-pill bg-label-success ms-1">v{{ $latest['version'] ?? '-' }}</span></button></li>
    </ul>

    <div class="tab-content p-0 bg-transparent shadow-none">
        {{-- Modules: pick one on the left, read it on the right --}}
        <div class="tab-pane fade show active" id="about-tab-modules" role="tabpanel">
            <div class="row g-4">
                <div class="col-lg-4 col-xl-3">
                    <div class="card about-picker">
                        <div class="card-body p-3">
                            <div class="input-group input-group-merge mb-2">
                                <span class="input-group-text"><i class="ti ti-search"></i></span>
                                <input type="search" class="form-control" placeholder="{{ $about['search'] }}" data-about-search>
                            </div>
                            <nav class="about-picker-list" role="tablist">
                                @foreach($groups as $group => $items)
                                    <div class="about-picker-group" data-about-group>
                                        <div class="about-picker-heading">{{ $group }}</div>
                                        @foreach($items as $module)
                                            <button type="button" class="about-picker-item {{ $loop->parent->first && $loop->first ? 'active' : '' }}" data-about-module="{{ $module['key'] }}" data-about-search-text="{{ strtolower($module['name'] . ' ' . $module['purpose']) }}">
                                                <i class="{{ $module['icon'] }}"></i>
                                                <span class="flex-grow-1 text-start">{{ $module['name'] }}</span>
                                                <div class="about-picker-serial">{{ $module['serial'] }}</div>
                                            </button>
                                        @endforeach
                                    </div>
                                @endforeach
                                <div class="small text-muted px-2 py-3 d-none" data-about-search-empty>{{ $about['search_empty'] }}</div>
                            </nav>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8 col-xl-9">
                    <div class="tab-content p-0 bg-transparent shadow-none">
                        @foreach($modules as $module)
                            @php
                                $previous = $modules[$loop->index - 1] ?? null;
                                $next = $modules[$loop->index + 1] ?? null;
                            @endphp
                            <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="about-{{ $module['key'] }}" role="tabpanel">
                                <div class="card about-module">
                                    <div class="about-module-head">
                                        <div class="about-module-icon"><i class="{{ $module['icon'] }}"></i></div>
                                        <div class="flex-grow-1 min-w-0">
                                            <div class="about-module-step">{{ __('about.module_of', ['serial' => $module['serial'], 'count' => $modules->count()]) }}</div>
                                            <h4 class="mb-1">{{ $module['name'] }}</h4>
                                            <div class="small text-muted"><i class="ti ti-menu-2 me-1"></i>{{ $module['menu'] }}</div>
                                        </div>
                                        @if($module['url'])
                                            <a href="{{ $module['url'] }}" class="btn btn-primary" data-ajax-link>{{ $about['open'] }} <i class="ti ti-arrow-right ms-1"></i></a>
                                        @endif
                                    </div>
                                    <div class="card-body">
                                        @if($module['purpose'])
                                            <p class="about-purpose">{{ $module['purpose'] }}</p>
                                        @endif

                                        <div class="row g-4">
                                            <div class="{{ $module['steps'] ? 'col-xl-7' : 'd-none' }}">
                                                @if($module['steps'])
                                                    <div class="about-block-title"><i class="ti ti-list-numbers"></i> {{ $about['steps_label'] }}</div>
                                                    <ol class="about-steps">
                                                        @foreach($module['steps'] as $step)
                                                            <li><span class="about-step-no">{{ $loop->iteration }}</span><span>{{ $step }}</span></li>
                                                        @endforeach
                                                    </ol>
                                                @endif
                                            </div>
                                            <div class="{{ $module['steps'] ? 'col-xl-5' : 'col-12' }}">
                                                <div class="about-side">
                                                    <div class="about-block-title"><i class="ti ti-git-merge"></i> {{ $about['depends_label'] }}</div>
                                                    @if($module['depends'])
                                                        <div class="d-flex flex-wrap gap-2">
                                                            @foreach($module['depends'] as $key)
                                                                <button type="button" class="about-chip" data-about-go="{{ $key }}">{{ $names[$key] ?? $key }} <i class="ti ti-arrow-up-right"></i></button>
                                                            @endforeach
                                                        </div>
                                                    @else
                                                        <div class="small text-muted">{{ $about['depends_none'] }}</div>
                                                    @endif
                                                </div>
                                                <div class="about-side about-side-warn">
                                                    <div class="about-block-title"><i class="ti ti-arrows-split-2"></i> {{ $about['affects_label'] }}</div>
                                                    <ul class="about-list">
                                                        @foreach($module['affects'] as $effect)
                                                            <li>{{ $effect }}</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>

                                        @if($module['notes'])
                                            <div class="about-tips">
                                                <div class="about-block-title"><i class="ti ti-bulb"></i> {{ $about['notes_label'] }}</div>
                                                <ul class="about-list">
                                                    @foreach($module['notes'] as $note)
                                                        <li>{{ $note }}</li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="about-module-foot">
                                        @if($previous)
                                            <button type="button" class="btn btn-label-secondary" data-about-go="{{ $previous['key'] }}"><i class="ti ti-arrow-left me-1"></i>{{ $previous['name'] }}</button>
                                        @else
                                            <span></span>
                                        @endif
                                        @if($next)
                                            <button type="button" class="btn btn-label-primary" data-about-go="{{ $next['key'] }}">{{ $next['name'] }}<i class="ti ti-arrow-right ms-1"></i></button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- The monthly work, in order --}}
        <div class="tab-pane fade" id="about-tab-flow" role="tabpanel">
            <div class="card">
                <div class="card-body p-4">
                    <h5 class="mb-4">{{ $about['flow_title'] }}</h5>
                    <div class="about-flow">
                        @foreach($about['flow'] as $step)
                            <div class="about-flow-step">
                                <div class="about-flow-icon"><i class="{{ $step['icon'] }}"></i><span>{{ $loop->iteration }}</span></div>
                                <div class="fw-bold mt-3">{{ $step['title'] }}</div>
                                <div class="small text-muted mt-1">{{ $step['text'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- Good to know --}}
        <div class="tab-pane fade" id="about-tab-concepts" role="tabpanel">
            <div class="row g-3">
                @foreach($about['concepts'] as $concept)
                    <div class="col-md-6 col-xl-4">
                        <div class="card h-100 about-concept">
                            <div class="card-body">
                                <span class="about-concept-icon"><i class="{{ $concept['icon'] }}"></i></span>
                                <h6 class="mt-3 mb-1">{{ $concept['title'] }}</h6>
                                <div class="small text-muted">{{ $concept['text'] }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- What came in each release: new, improved, fixed, and how it was before --}}
        <div class="tab-pane fade" id="about-tab-releases" role="tabpanel">
            <div class="about-releases">
                @foreach($releases as $release)
                    @php
                        $counts = $kindCounts($release);
                        [$day, $monthYear] = array_pad(explode(' ', $release['date'], 2), 2, '');
                        // Several releases on one day: the date once, the newest release first.
                        $newDay = $loop->first || $releases[$loop->index - 1]['date'] !== $release['date'];
                    @endphp
                    <div class="about-release {{ $loop->first ? 'is-latest' : '' }} {{ $newDay ? '' : 'is-same-day' }}">
                        <div class="about-release-date">
                            @if($newDay)
                                <div class="about-release-day">{{ $day }}</div>
                                <div class="about-release-month">{{ $monthYear }}</div>
                            @endif
                        </div>
                        <div class="about-release-card">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="about-release-version">v{{ $release['version'] }}</span>
                                @if($loop->first)
                                    <span class="badge bg-success">{{ $about['latest'] }}</span>
                                @endif
                                <h5 class="mb-0 about-release-title">{{ $release['title'] }}</h5>
                            </div>
                            <div class="about-release-meta">
                                @foreach($kinds as $kind => $meta)
                                    @if(($counts[$kind] ?? 0) > 0)
                                        <span class="badge bg-label-{{ $meta['class'] }}"><i class="{{ $meta['icon'] }} me-1"></i>{{ $counts[$kind] }} {{ $meta['label'] }}</span>
                                    @endif
                                @endforeach
                            </div>
                            <div class="about-changes">
                                @foreach($release['changes'] as [$kind, $what, $before, $now])
                                    @php $meta = $kinds[$kind] ?? $kinds['new']; @endphp
                                    <div class="about-change">
                                        <div class="about-change-head">
                                            <span class="badge bg-label-{{ $meta['class'] }} about-change-kind"><i class="{{ $meta['icon'] }} me-1"></i>{{ $meta['label'] }}</span>
                                            <span class="fw-semibold">{{ $what }}</span>
                                        </div>
                                        @if($before)
                                            <div class="about-change-compare">
                                                <div class="about-change-before"><span>{{ $about['before'] }}</span>{{ $before }}</div>
                                                <i class="ti ti-arrow-right about-change-arrow"></i>
                                                <div class="about-change-now"><span>{{ $about['now'] }}</span>{{ $now }}</div>
                                            </div>
                                        @else
                                            <div class="about-change-text">{{ $now }}</div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
