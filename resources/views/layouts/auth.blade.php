<!DOCTYPE html>
<html
  lang="en"
  class="light-style layout-wide"
  dir="ltr"
  data-theme="theme-default"
  data-assets-path="{{ asset('vuexy/assets') }}/">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $appSettings['app_name'] ?? 'Payroll System')</title>
    @php $favicon = config('payroll.defaults.favicon'); @endphp
    <link rel="icon" type="image/png" href="{{ preg_match('#^https?://#', (string) $favicon) ? $favicon : asset($favicon ?: 'vuexy/assets/img/favicon/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/fonts/tabler-icons.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/css/rtl/core.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/css/rtl/theme-default.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/css/demo.css') }}">
    <link rel="stylesheet" href="{{ asset('css/payroll.css') }}">
    <script src="{{ asset('vuexy/assets/vendor/js/helpers.js') }}"></script>
    <script src="{{ asset('vuexy/assets/js/config.js') }}"></script>
    <style>{!! \App\Support\AccentColors::css($appSettings['accent_color'] ?? null) !!}</style>
    @include('layouts.partials.font')
    {{-- Back / Forward from the browser's memory (bfcache): ask the server again, so a page from before
         login / logout is never shown as it was. --}}
    <script>window.addEventListener('pageshow', function (event) { if (event.persisted) { window.location.reload(); } });</script>
</head>
<body>
    <div class="payroll-auth-shell">
        <div class="payroll-auth-frame">
            <div class="d-none d-lg-flex payroll-auth-left">
                <div class="auth-cover-content">
                    <div class="auth-brand-row">
                        <div class="d-flex align-items-center gap-2">
                            @if(!empty($appSettings['logo_path']))
                                <img src="{{ asset($appSettings['logo_path']) }}" class="app-logo-img app-logo-img-wide" alt="{{ $appSettings['app_name'] ?? 'Baidyanath' }}">
                            @else
                                <span class="badge bg-primary rounded-1 p-2"><i class="ti ti-currency-rupee ti-sm"></i></span>
                                <span class="h4 mb-0 fw-bold">{{ $appSettings['app_name'] ?? 'Payroll System' }}</span>
                            @endif
                        </div>
                    </div>

                    <div class="auth-hero-copy">
                        <span class="badge bg-label-primary mb-3">Baidyanath HRMS</span>
                        <h1 class="auth-title">Payroll operations for Baidyanath teams.</h1>
                        <p class="auth-copy">Manage employee access, salary runs, profiles, and payroll settings with one consistent internal workspace.</p>
                    </div>

                    <div class="payroll-auth-visual">
                        <div class="payroll-gif-card">
                            <img src="@yield('auth_illustration', asset('brand/baidyanath-auth.svg'))" alt="Baidyanath payroll illustration">
                            <span class="coin coin-1">₹</span>
                            <span class="coin coin-2">₹</span>
                            <span class="coin coin-3">₹</span>
                            <div class="payroll-bars">
                                <span></span><span></span><span></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="payroll-auth-right">
                <div class="payroll-auth-card">
                    @yield('content')
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('vuexy/assets/vendor/libs/jquery/jquery.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/libs/popper/popper.js') }}"></script>
    <script src="{{ asset('vuexy/assets/vendor/js/bootstrap.js') }}"></script>
    <script src="{{ asset('vuexy/assets/js/main.js') }}"></script>
</body>
</html>
