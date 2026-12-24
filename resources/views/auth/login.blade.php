@extends('layouts.auth')

@section('title', 'Login - Baidyanath Payroll')
@section('auth_illustration', asset('brand/baidyanath-auth.svg'))

@section('content')
    <div class="mb-4 text-center text-lg-start">
        <div class="d-lg-none d-flex align-items-center gap-2 mb-4">
            @if(!empty($appSettings['logo_path']))
                <img src="{{ asset($appSettings['logo_path']) }}" class="app-logo-img app-logo-img-wide" alt="{{ $appSettings['app_name'] ?? 'Baidyanath' }}">
            @else
                <span class="badge bg-primary rounded-1 p-2"><i class="ti ti-currency-rupee ti-sm"></i></span>
                <span class="h4 mb-0 fw-bold">{{ $appSettings['app_name'] ?? 'Payroll' }}</span>
            @endif
        </div>
        <span class="badge bg-label-primary mb-3">Secure Login</span>
        <h3 class="mb-1">Welcome back</h3>
        <p class="text-muted mb-0">Login to continue to the Baidyanath payroll workspace.</p>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}">
        @csrf
        <div class="mb-3">
            <label class="form-label">Email <span class="text-danger">*</span></label>
            <input type="email" name="email" class="form-control" value="{{ old('email') }}" required autofocus>
        </div>
        <div class="mb-3 form-password-toggle">
            <div class="d-flex justify-content-between">
                <label class="form-label">Password <span class="text-danger">*</span></label>
            </div>
            <input type="password" name="password" class="form-control" required>
        </div>
        <div class="mb-3">
            <label class="form-check">
                <input type="checkbox" name="remember" class="form-check-input">
                <span class="form-check-label">Remember me</span>
            </label>
        </div>
        <button class="btn btn-primary d-grid w-100 auth-submit-btn" type="submit">Login</button>
    </form>

    <p class="text-center text-muted mt-4 mb-0">Account access is created by the administrator.</p>
@endsection
