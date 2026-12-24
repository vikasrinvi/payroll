<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Account /</span> My Profile @include('shared.page-help', ['key' => 'profile'])</h4>
    <p class="text-muted mb-0">Every login user can manage their own profile.</p>
</div>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0">Profile Details</h5>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" data-ajax-form class="row g-3">
            @csrf
            @method('PUT')
            <div class="col-md-6">
                <label class="form-label">Name</label>
                <input name="name" class="form-control" value="{{ $user->name }}" required maxlength="160" data-rule="person_name">
            </div>
            <div class="col-md-6">
                <label class="form-label">Email</label>
                <input name="email" type="email" class="form-control" value="{{ $user->email }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Phone</label>
                <input name="phone" class="form-control" value="{{ $user->phone }}" maxlength="40" data-rule="phone" inputmode="tel">
            </div>
            <div class="col-md-6">
                <label class="form-label">Avatar</label>
                <input name="avatar" type="file" accept="image/*" class="form-control">
                @if($user->avatar_path)
                    <div class="mt-2 d-flex align-items-center gap-2">
                        <img src="{{ asset($user->avatar_path) }}" class="settings-logo-preview rounded-circle" alt="Avatar">
                        <span class="text-muted">Current avatar</span>
                    </div>
                @endif
            </div>
            <div class="col-md-6">
                <label class="form-label">New Password</label>
                <input name="password" type="password" class="form-control" minlength="8" autocomplete="new-password">
            </div>
            <div class="col-md-6">
                <label class="form-label">Confirm Password</label>
                <input name="password_confirmation" type="password" class="form-control" autocomplete="new-password">
            </div>
            <div class="col-12">
                <button class="btn btn-primary" type="submit">
                    <i class="ti ti-device-floppy me-1"></i> Save Profile
                </button>
            </div>
        </form>
    </div>
</div>
