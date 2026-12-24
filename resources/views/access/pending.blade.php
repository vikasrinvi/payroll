<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $accessPending['title'] ?? 'Please contact the admin' }}</title>
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/fonts/tabler-icons.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/css/rtl/core.css') }}">
    <link rel="stylesheet" href="{{ asset('vuexy/assets/vendor/css/rtl/theme-default.css') }}">
    <link rel="stylesheet" href="{{ asset('css/payroll.css') }}">
</head>
<body>
    <main class="access-pending-page">
        <section class="access-pending-panel">
            <div class="access-pending-icon">
                <i class="ti ti-lock-access"></i>
            </div>
            <h1>{{ $accessPending['title'] ?? 'Please contact the admin' }}</h1>
            <p>{{ $accessPending['message'] ?? 'Your role is not assigned yet.' }}</p>
            @if(!empty($accessPending['support_email']))
                <a class="btn btn-primary" href="mailto:{{ $accessPending['support_email'] }}">
                    {{ $accessPending['support_label'] ?? 'Contact Admin' }}
                </a>
            @endif
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button class="btn btn-label-secondary" type="submit">Logout</button>
            </form>
        </section>
    </main>
</body>
</html>
