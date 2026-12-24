@php
    $isDarkMode = ($appSettings['theme_mode'] ?? 'light') === 'dark';
@endphp
<!DOCTYPE html>
<html
    lang="en"
    class="{{ $isDarkMode ? 'dark-style' : 'light-style' }} layout-navbar-fixed layout-menu-fixed layout-compact"
    dir="ltr"
    data-theme="theme-default"
    data-assets-path="{{ asset('vuexy/assets') }}/"
    data-template="vertical-menu-template-no-customizer">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="tasks-url" content="{{ route('tasks.mine') }}">
    <meta name="code-check-url" content="{{ route('code-check') }}">
    <title>{{ $appSettings['app_name'] ?? config('payroll.defaults.app_name') }}</title>
    @php $favicon = config('payroll.defaults.favicon'); @endphp
    <link rel="icon" type="image/png" href="{{ preg_match('#^https?://#', (string) $favicon) ? $favicon : asset($favicon ?: 'vuexy/assets/img/favicon/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/fonts/tabler-icons.css') }}">
    <link rel="stylesheet" href="{{ asset($isDarkMode ? 'vuexy/assets/vendor/css/rtl/core-dark.css' : 'vuexy/assets/vendor/css/rtl/core.css') }}">
    <link rel="stylesheet" href="{{ asset($isDarkMode ? 'vuexy/assets/vendor/css/rtl/theme-default-dark.css' : 'vuexy/assets/vendor/css/rtl/theme-default.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/css/demo.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/libs/node-waves/node-waves.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/libs/datatables-bs5/datatables.bootstrap5.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/libs/datatables-responsive-bs5/responsive.bootstrap5.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/libs/datatables-buttons-bs5/buttons.bootstrap5.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/libs/datatables-checkboxes-jquery/datatables.checkboxes.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/libs/select2/select2.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/libs/sweetalert2/sweetalert2.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/libs/apex-charts/apex-charts.css') }}">
    <link rel="stylesheet" href="{{ asset('css/payroll.css') }}?v={{ filemtime(public_path('css/payroll.css')) }}">
    <script src="{{ asset('vuexy/assets/vendor/js/helpers.js') }}"></script>
    <script src="{{ asset('vuexy/assets/js/config.js') }}"></script>
    <style>{!! \App\Support\AccentColors::css($appSettings['accent_color'] ?? null) !!}</style>
    @include('layouts.partials.font')
    {{-- Back / Forward from the browser's memory (bfcache): ask the server again, so a page from before
         login / logout is never shown as it was. --}}
    <script>window.addEventListener('pageshow', function (event) { if (event.persisted) { window.location.reload(); } });</script>
</head>
{{-- A category role's user: every Employee Category control is fixed on their category (employee-picker.js). --}}
<body @if($categoryLock !== null) data-category-lock="{{ $categoryLock }}" @endif>
    <div id="app-loader" class="app-loader app-loader-{{ $appSettings['loader_style'] ?? 'spinner' }}">
        <div class="loader-mark"></div>
    </div>
    <div class="layout-wrapper layout-content-navbar">
        <div class="layout-container">
            <aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
                <div class="app-brand demo">
                    <a href="{{ route('dashboard') }}" class="app-brand-link" data-ajax-link>
                        <span class="app-brand-logo demo">
                            @if(!empty($appSettings['logo_path']))
                                <img src="{{ asset($appSettings['logo_path']) }}" alt="{{ $appSettings['app_name'] ?? 'Baidyanath' }}" class="app-logo-img app-logo-img-wide">
                            @else
                                <span class="badge bg-primary rounded-1 p-2"><i class="ti ti-currency-rupee ti-sm"></i></span>
                            @endif
                        </span>
                        @if(empty($appSettings['logo_path']))
                            <span class="app-brand-text demo menu-text fw-bold">{{ $appSettings['app_name'] ?? 'Payroll' }}</span>
                        @endif
                    </a>
                    <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto">
                        <i class="ti menu-toggle-icon d-none d-xl-block ti-sm align-middle"></i>
                        <i class="ti ti-x d-block d-xl-none ti-sm align-middle"></i>
                    </a>
                </div>
                <div class="menu-inner-shadow"></div>
                <ul class="menu-inner py-1">
                    {{-- Only the pages this user may open; a section with none is left out (App\View\Composers\LayoutComposer). --}}
                    @foreach($menuSections as $section)
                        @php $visibleItems = collect($section['items']); @endphp
                        @php $sectionNumber = ($sectionNumber ?? 0) + 1; @endphp
                        <li class="menu-header small text-uppercase">
                            {{-- Numbered by what this user can see, so hidden sections leave no gap. --}}
                            <span class="menu-header-text">{{ $sectionNumber }}. {{ preg_replace('/^\d+\.\s*/', '', $section['title']) }}</span>
                        </li>
                        @foreach($visibleItems as $item)
                            @php
                                $routeName = $item['route'];
                                $children = collect($item['children']);
                                $isActive = $activeMenuRoute === $routeName || $children->pluck('route')->contains($activeMenuRoute);
                            @endphp
                            <li class="menu-item {{ $isActive ? 'active open' : '' }}">
                                <a href="{{ route($routeName) }}" class="menu-link {{ $children->isNotEmpty() ? 'menu-toggle' : '' }}" @if($children->isEmpty()) data-ajax-link @endif>
                                    <i class="menu-icon tf-icons {{ $item['icon'] }}"></i>
                                    <div>{{ $item['label'] }}</div>
                                </a>
                                @if($children->isNotEmpty())
                                    <ul class="menu-sub">
                                        @foreach($children as $child)
                                            <li class="menu-item {{ request()->routeIs($child['route']) ? 'active' : '' }}">
                                                <a href="{{ route($child['route']) }}" class="menu-link" data-ajax-link>
                                                    <div>{{ $child['label'] }}</div>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    @endforeach
                </ul>
            </aside>

            <div class="layout-page">
                <nav class="layout-navbar container-xxl navbar navbar-expand-xl navbar-detached align-items-center bg-navbar-theme" id="layout-navbar">
                    <div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0 d-xl-none">
                        <a class="nav-item nav-link px-0 me-xl-4" href="javascript:void(0)">
                            <i class="ti ti-menu-2 ti-sm"></i>
                        </a>
                    </div>
                    <div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">
                        <div class="navbar-nav align-items-center">
                            <span class="text-muted">{{ $appSettings['app_name'] ?? 'Payroll System' }}</span>
                        </div>
                        <ul class="navbar-nav flex-row align-items-center ms-auto">
                            <li class="nav-item navbar-dropdown dropdown-user dropdown ms-3">
                                <a class="nav-link dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown">
                                    <div class="avatar avatar-online">
                                        @if($currentUser->avatar_path)
                                            <img src="{{ asset($currentUser->avatar_path) }}" alt="Avatar" class="rounded-circle">
                                        @else
                                            <span class="avatar-initial rounded-circle bg-label-primary">{{ strtoupper(substr($currentUser->name, 0, 1)) }}</span>
                                        @endif
                                    </div>
                                </a>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li>
                                        <span class="dropdown-item">
                                            <span class="fw-medium d-block">{{ $currentUser->name }}</span>
                                            <small class="text-muted">{{ $currentUser->email }}</small>
                                        </span>
                                    </li>
                                    <li><div class="dropdown-divider"></div></li>
                                    <li>
                                        <a href="{{ route('profile.edit') }}" class="dropdown-item" data-ajax-link>
                                            <i class="ti ti-user-circle me-2 ti-sm"></i>
                                            <span class="align-middle">My Profile</span>
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('settings.edit') }}" class="dropdown-item" data-ajax-link>
                                            <i class="ti ti-settings me-2 ti-sm"></i>
                                            <span class="align-middle">Settings</span>
                                        </a>
                                    </li>
                                    <li><div class="dropdown-divider"></div></li>
                                    <li>
                                        <form method="POST" action="{{ route('logout') }}" id="logout-form">
                                            @csrf
                                            <button type="submit" class="dropdown-item">
                                                <i class="ti ti-logout me-2 ti-sm"></i>
                                                <span class="align-middle">Logout</span>
                                            </button>
                                        </form>
                                    </li>
                                </ul>
                            </li>
                        </ul>
                    </div>
                </nav>

                <div class="content-wrapper">
                    <main id="ajax-content" class="container-xxl flex-grow-1 container-p-y">
                        @include($contentView)
                    </main>
                    <footer class="content-footer footer bg-footer-theme">
                        <div class="container-xxl">
                            <div class="footer-container d-flex align-items-center justify-content-between py-2 flex-md-row flex-column">
                                <div>© {{ date('Y') }} {{ $appSettings['app_name'] ?? 'Baidyanath Payroll' }}</div>
                                <div class="d-none d-lg-inline-block">Payroll Management System</div>
                            </div>
                        </div>
                    </footer>
                    <div class="content-backdrop fade"></div>
                </div>
            </div>
        </div>
        <div class="layout-overlay layout-menu-toggle"></div>
        <div class="drag-target"></div>
    </div>

    <div id="toast-area" class="position-fixed top-0 end-0 p-3"></div>

    <script src="{{ asset('vuexy/assets/vendor/libs/jquery/jquery.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/libs/popper/popper.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/js/bootstrap.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/libs/node-waves/node-waves.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/libs/hammer/hammer.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/libs/datatables-bs5/datatables-bootstrap5.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/libs/select2/select2.js') }}"></script>
<script src="{{ asset('vuexy/assets/vendor/libs/sweetalert2/sweetalert2.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/js/menu.js') }}"></script>
    <script src="{{ asset('vuexy/assets/js/main.js') }}"></script>
    <script>
        // Wording for scripts comes from resources/lang/en/js.php.
        window.PayrollMessages = @json(__('js'));
        // Field rules shared with the server (config/field_rules.php), used by js/form-validation.js.
        window.PayrollFieldRules = @json(\App\Rules\FieldRule::forBrowser());
        // One wait for every search box (config/payroll.php search_delay_ms).
        // Scripts of this page; a page opened later from newer scripts is loaded in full (js/payroll-ajax.js).
        window.PAYROLL_ASSET_VERSION = @json(\App\Support\AssetVersion::current());
        window.PAYROLL_SEARCH_DELAY = {{ (int) config('payroll.search_delay_ms', 450) }};
        window.payrollText = function (key, replace) {
            var text = window.PayrollMessages[key] || key;
            Object.keys(replace || {}).forEach(function (name) {
                text = text.split(':' + name).join(replace[name]);
            });
            return text;
        };
    </script>
    <script src="{{ asset('js/form-validation.js') }}?v={{ filemtime(public_path('js/form-validation.js')) }}"></script>
    <script src="{{ asset('js/month-picker.js') }}?v={{ filemtime(public_path('js/month-picker.js')) }}"></script>
    <script src="{{ asset('js/paged-table.js') }}?v={{ filemtime(public_path('js/paged-table.js')) }}"></script>
<script src="{{ asset('js/employee-picker.js') }}?v={{ filemtime(public_path('js/employee-picker.js')) }}"></script>
<script src="{{ asset('js/employee-sheet.js') }}?v={{ filemtime(public_path('js/employee-sheet.js')) }}"></script>
    <script src="{{ asset('js/rbac.js') }}?v={{ filemtime(public_path('js/rbac.js')) }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/libs/apex-charts/apexcharts.js') }}"></script>
    <script src="{{ asset('js/dashboard.js') }}?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
    <script src="{{ asset('js/server-table.js') }}?v={{ filemtime(public_path('js/server-table.js')) }}"></script>
    <script src="{{ asset('js/report-builder.js') }}?v={{ filemtime(public_path('js/report-builder.js')) }}"></script>
<script src="{{ asset('js/quick-attendance.js') }}?v={{ filemtime(public_path('js/quick-attendance.js')) }}"></script>
<script src="{{ asset('js/quick-salary.js') }}?v={{ filemtime(public_path('js/quick-salary.js')) }}"></script>
<script src="{{ asset('js/quick-employee.js') }}?v={{ filemtime(public_path('js/quick-employee.js')) }}"></script>
<script src="{{ asset('js/quick-adjust.js') }}?v={{ filemtime(public_path('js/quick-adjust.js')) }}"></script>
<script src="{{ asset('js/quick-holiday.js') }}?v={{ filemtime(public_path('js/quick-holiday.js')) }}"></script>
<script src="{{ asset('js/sql-query.js') }}?v={{ filemtime(public_path('js/sql-query.js')) }}"></script>
<script src="{{ asset('js/month-range.js') }}?v={{ filemtime(public_path('js/month-range.js')) }}"></script>
<script src="{{ asset('js/payslips.js') }}?v={{ filemtime(public_path('js/payslips.js')) }}"></script>
<script src="{{ asset('js/about.js') }}?v={{ filemtime(public_path('js/about.js')) }}"></script>
<script src="{{ asset('js/form-info.js') }}?v={{ filemtime(public_path('js/form-info.js')) }}"></script>
<script src="{{ asset('js/company-style.js') }}?v={{ filemtime(public_path('js/company-style.js')) }}"></script>
<script src="{{ asset('js/tasks.js') }}?v={{ filemtime(public_path('js/tasks.js')) }}"></script>
<script src="{{ asset('js/activity-log.js') }}?v={{ filemtime(public_path('js/activity-log.js')) }}"></script>
<script src="{{ asset('js/quick-add.js') }}?v={{ filemtime(public_path('js/quick-add.js')) }}"></script>
<script src="{{ asset('js/code-from-name.js') }}?v={{ filemtime(public_path('js/code-from-name.js')) }}"></script>
{{-- Read-only details loaded on demand: any link with data-view-modal opens its page here. --}}
<div class="modal fade" id="appViewModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title mb-0" data-view-modal-title></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" data-view-modal-body></div>
        </div>
    </div>
</div>
{{-- Page guide opened by the (i) next to a page title (shared/page-help). --}}
<div class="modal fade" id="pageHelpModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            {{-- The title sits in the header, so the close button has its own room (an empty header let the body cover it). --}}
            <div class="modal-header">
                <h4 class="modal-title mb-0" data-page-help-title></h4>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body page-help-body pt-0" data-page-help-body></div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">{{ __('help.labels.close') }}</button>
            </div>
        </div>
    </div>
</div>
<script>
    // (i) next to a page title: show that page's guide.
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-page-help]');
        if (!button) {
            return;
        }
        const guide = document.querySelector(`template[data-page-help-content="${button.getAttribute('data-page-help')}"]`);
        const modal = document.getElementById('pageHelpModal');
        if (!guide || !modal) {
            return;
        }
        modal.querySelector('[data-page-help-title]').textContent = guide.getAttribute('data-page-help-title') || '';
        modal.querySelector('[data-page-help-body]').innerHTML = guide.innerHTML;
        // Opened from inside a form popup: shown on top of it, and the form stays open behind.
        modal.classList.toggle('page-help-on-top', !!button.closest('.modal.show'));
        bootstrap.Modal.getOrCreateInstance(modal).show();
    });
    document.getElementById('pageHelpModal')?.addEventListener('shown.bs.modal', (event) => {
        if (event.target.classList.contains('page-help-on-top')) {
            const backdrops = document.querySelectorAll('.modal-backdrop');
            backdrops[backdrops.length - 1]?.classList.add('page-help-backdrop');
        }
    });
    document.getElementById('pageHelpModal')?.addEventListener('hidden.bs.modal', () => {
        // The form popup behind is still open: keep the page from scrolling under it.
        if (document.querySelector('.modal.show')) {
            document.body.classList.add('modal-open');
        }
    });
</script>
    <script src="{{ asset('js/payroll-ajax.js') }}?v={{ filemtime(public_path('js/payroll-ajax.js')) }}"></script>
</body>
</html>
