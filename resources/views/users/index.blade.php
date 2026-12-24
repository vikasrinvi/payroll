<div class="mb-4">
    <h4 class="mb-1"><span class="text-muted fw-light">Security /</span> Users @include('shared.page-help', ['key' => 'users'])</h4>
    <p class="text-muted mb-0">Everyone who can log in. A user need not be an employee; an employee's own login is made from Employees → <i class="ti ti-dots-vertical"></i> → Create Login.</p>
</div>

@include('shared.server-table', ['table' => $usersTable])

@if($canManageUsers)
    @include('shared.form-modal', [
        'modalId' => 'userModal',
        'title' => 'Add User',
        'storeAction' => route('users.store'),
        // A category user has one group: it is picked already.
        'fields' => collect(config('payroll.forms.user'))->map(function ($field) use ($roleGroups) {
            return $field['name'] === 'role_group' && count($roleGroups) === 1 ? $field + ['default' => (string) array_key_first($roleGroups)] : $field;
        })->all(),
        'selectOptions' => ['role_groups' => $roleGroups, 'roles' => $roles->pluck('name', 'id')->all()],
        'optionParents' => ['roles' => $roles->mapWithKeys(function ($role) { return [$role->id => $role->groupKey()]; })->all()],
    ])
@endif
