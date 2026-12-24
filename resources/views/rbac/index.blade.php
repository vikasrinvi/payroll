<div class="mb-4">
    <h4 class="mb-1">Roles List @include('shared.page-help', ['key' => 'roles'])</h4>
    <p class="text-muted mb-0 rbac-intro">A role provides access to predefined menus and features so each user sees only what they need.</p>
</div>

{{-- One section per group: Internal (the whole software) and each Employee Category with its own roles (RbacRepository::roleSections). --}}
@foreach($roleSections as $groupKey => $section)
    <div class="d-flex align-items-baseline gap-2 mb-2 mt-2 role-group-head">
        <h5 class="mb-0">{{ $section['title'] }}</h5>
        <span class="text-muted small">{{ $section['description'] }}</span>
    </div>
    {{-- Cards of one size; two rows show, the rest scroll inside the group. --}}
    <div class="role-group-scroll mb-4">
    <div class="row g-4">
        @foreach($section['roles'] as $role)
            <div class="col-xl-4 col-lg-6">
                <div class="card role-card h-100 {{ $role->code === 'super_admin' ? 'role-locked' : '' }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div>
                                <span class="text-muted">Total {{ $role->users->count() }} users</span>
                                <h4 class="mb-0 mt-3 role-card-name" title="{{ $role->name }}">{{ $role->name }}</h4>
                            </div>
                            <div class="avatar-stack">
                                @forelse($role->users->take(6) as $user)
                                    <span class="avatar avatar-sm">
                                        @if($user->avatar_path)
                                            <img src="{{ asset($user->avatar_path) }}" class="rounded-circle" alt="Avatar">
                                        @else
                                            <span class="avatar-initial rounded-circle bg-label-primary">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                                        @endif
                                    </span>
                                @empty
                                    <span class="badge bg-label-secondary">No users</span>
                                @endforelse
                            </div>
                        </div>
                        <div class="role-card-footer">
                            @if($role->code === 'super_admin')
                                @php
                                    $explicitCodes = config('payroll_permissions.explicit_permissions', []);
                                    $hasEmployeeLogin = $role->permissions->whereIn('code', $explicitCodes)->isNotEmpty();
                                @endphp
                                <div>
                                    <span class="text-muted role-lock-text d-block">Default role locked</span>
                                    @if($canManageRoles)
                                        <form method="POST" action="{{ route('rbac.roles.explicit', $role) }}" data-ajax-form class="mt-1"
                                            data-confirm-title="{{ __('messages.confirm_titles.' . ($hasEmployeeLogin ? 'employee_login_off' : 'employee_login_on')) }}"
                                            data-confirm="{{ __('messages.confirm.' . ($hasEmployeeLogin ? 'employee_login_off' : 'employee_login_on'), ['role' => $role->name]) }}">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="enable" value="{{ $hasEmployeeLogin ? 0 : 1 }}">
                                            <button type="submit" class="btn btn-sm btn-icon {{ $hasEmployeeLogin ? 'btn-label-secondary' : 'btn-label-primary' }}" title="Employee Login – {{ $hasEmployeeLogin ? 'remove access' : 'give access' }}" aria-label="Employee Login: {{ $hasEmployeeLogin ? 'Remove access' : 'Give access' }}">
                                                <i class="ti {{ $hasEmployeeLogin ? 'ti-eye-off' : 'ti-eye' }}"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @else
                                <button type="button" class="btn btn-link px-0 role-edit-btn"
                                    data-action="{{ route('rbac.roles.update', $role) }}"
                                    data-title="Edit {{ $role->name }}"
                                    data-code="{{ $role->code }}"
                                    data-name="{{ $role->name }}"
                                    data-status="{{ $role->status }}"
                                    data-group="{{ $role->groupKey() }}"
                                    data-permissions="{{ e(json_encode($role->permissions->pluck('id')->values())) }}">
                                    Edit Role
                                </button>
                            @endif
                            @if(! $role->isDefault() && $canManageRoles)
                                <form method="POST" action="{{ route('rbac.roles.destroy', $role) }}" data-ajax-form
                                    data-confirm-title="Remove this role?" data-confirm-button="Yes, remove"
                                    data-confirm="{{ $role->name }} will be removed. A role that users still have cannot be removed: give them another role first.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-icon btn-label-danger" title="Remove role" aria-label="Remove {{ $role->name }}"><i class="ti ti-trash"></i></button>
                                </form>
                            @elseif($role->isDefault())
                                <span class="role-copy-icon" title="Default role: cannot be removed"><i class="ti ti-lock text-muted ti-md"></i></span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach

        @if($canManageRoles && $section['can_add'])
            <div class="col-xl-4 col-lg-6">
                <div class="card role-card role-add-card h-100">
                    <div class="card-body role-add-body">
                        <div class="role-add-illustration">
                            <img src="{{ asset('vuexy/assets/img/illustrations/add-new-roles.png') }}" alt="Add role">
                        </div>
                        <div class="role-add-content">
                            <button type="button" class="btn btn-primary mb-3 js-add-role" data-group="{{ $groupKey }}" @if($loop->first) id="addRoleBtn" @endif>Add New Role</button>
                            <p class="text-muted mb-0">Add a role to {{ $section['title'] }}</p>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
    </div>
@endforeach

@include('shared.server-table', ['table' => $usersTable])

@component('shared.modal-shell', ['modalId' => 'roleModal'])
    <div class="text-center mb-4">
        <h3 class="mb-2" id="roleModalTitle">Add New Role</h3>
        <p class="text-muted mb-0">Set role permissions</p>
    </div>
    @include('shared.form-info', ['class' => 'mb-3', 'items' => [['Role Name', __('field_help.pages.rbac.role_name')]]])
    <form id="roleForm" method="POST" action="{{ route('rbac.roles.store') }}" data-store-action="{{ route('rbac.roles.store') }}" data-ajax-form>
        @csrf
        <input type="hidden" name="_method" value="POST" data-role-method>
        <div class="mb-4">
            <label class="form-label">Role Name</label>
            <input name="name" class="form-control form-control-lg" placeholder="Enter a role name" required maxlength="120" data-rule="title">
            <input name="code" type="hidden" data-role-code-field>
        </div>
        <div class="mb-4">
            <label class="form-label">Group</label>
            <select name="group" class="form-select" required
                data-grantable-internal="{{ e(json_encode($grantable['internal'])) }}"
                data-grantable-category="{{ e(json_encode($grantable['category'])) }}">
                @foreach($roleGroups as $groupKey => $groupName)
                    <option value="{{ $groupKey }}">{{ $groupName }}</option>
                @endforeach
            </select>
            <div class="form-text">Internal roles see every category. A category's roles see only that category's employees. Only the permissions you have yourself are listed.</div>
            <select name="status" class="form-select d-none">
                <option value="{{ \App\Support\PayrollConstants::STATUS_ACTIVE }}">Active</option>
                <option value="{{ \App\Support\PayrollConstants::STATUS_INACTIVE }}">Inactive</option>
            </select>
        </div>
        <h4 class="mb-3">Role Permissions</h4>
        @php
            // One row per module, one column per kind of access; a module without that access shows a dash.
            $permissionColumns = ['read' => 'Read', 'write' => 'Write', 'create' => 'Create', 'delete' => 'Delete', 'other' => 'Other'];
            $columnOf = function (string $action) {
                return [
                    'view' => 'read',
                    'update' => 'write', 'manage' => 'write', 'manage_roles' => 'write',
                    'create' => 'create', 'calculate' => 'create',
                    'delete' => 'delete',
                ][$action] ?? 'other';
            };
            $groupNames = config('payroll_permissions.groups', []);
            $groupOrder = array_flip(array_keys($groupNames));
            $permissionGroups = $permissions->where('code', '!=', '*')
                ->groupBy(function ($permission) {
                    return explode('.', $permission->code)[0];
                })
                ->sortBy(function ($items, $group) use ($groupOrder) {
                    return $groupOrder[$group] ?? 999;
                });
        @endphp
        <label class="form-check mb-3">
            <input type="checkbox" class="form-check-input" id="roleSelectAll">
            <span class="form-check-label fw-medium">Administrator Access: select all</span>
        </label>
        <div class="role-permission-table-wrap">
            <table class="table table-sm align-middle mb-0 role-permission-table">
                <thead>
                    <tr>
                        <th>Module</th>
                        @foreach($permissionColumns as $columnLabel)
                            <th class="text-center">{{ $columnLabel }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($permissionGroups as $group => $groupPermissions)
                        @php
                            $byColumn = $groupPermissions->groupBy(function ($permission) use ($columnOf) {
                                return $columnOf(explode('.', $permission->code)[1] ?? $permission->code);
                            });
                        @endphp
                        <tr class="role-permission-tr">
                            <td class="role-permission-title">
                                {{ $groupNames[$group] ?? ucwords(str_replace('_', ' ', $group)) }}
                                @if($group === 'self_service')
                                    <div class="small text-muted fw-normal">Hidden from everyone, even Super Admin, until ticked here.</div>
                                @endif
                            </td>
                            @foreach(array_keys($permissionColumns) as $column)
                                <td class="text-center">
                                    @forelse($byColumn->get($column, collect()) as $permission)
                                        <label class="form-check form-check-inline m-0 role-permission-check" title="{{ $permission->name }}">
                                            <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" class="form-check-input" aria-label="{{ $permission->name }}">
                                            @if($column === 'other')
                                                <span class="form-check-label small">{{ ucwords(str_replace('_', ' ', explode('.', $permission->code)[1] ?? '')) }}</span>
                                            @endif
                                        </label>
                                    @empty
                                        <span class="text-muted">–</span>
                                    @endforelse
                                    @if($byColumn->get($column, collect())->isNotEmpty())
                                        <span class="text-muted role-permission-none d-none">–</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="text-center mt-4">
            <button class="btn btn-primary me-sm-3 me-1" type="submit">Submit</button>
            <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
        </div>
    </form>
@endcomponent

@component('shared.modal-shell', ['modalId' => 'userRoleModal'])
    <div class="text-center mb-4">
        <h3 class="mb-2" id="userRoleModalTitle">Edit User Role</h3>
        <p class="text-muted mb-0">Only one role can be assigned to a user. The role's group decides which Employee Category they see.</p>
    </div>
    @include('shared.form-info', ['class' => 'mb-3', 'items' => [['Assign Role', __('field_help.pages.rbac.assign')]]])
    <form id="userRoleForm" method="POST" action="#" data-ajax-form>
        @csrf
        @method('PUT')
        <div class="mb-4">
            <label class="form-label">Assign Role</label>
            <select name="role_id" class="form-select form-select-lg">
                <option value="">No role assigned</option>
                @foreach($roleOptions as $groupName => $groupRoles)
                    <optgroup label="{{ $groupName }}">
                        @foreach($groupRoles as $roleId => $roleName)
                            <option value="{{ $roleId }}">{{ $roleName }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div class="text-center">
            <button class="btn btn-primary me-sm-3 me-1" type="submit">Submit</button>
            <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
        </div>
    </form>
@endcomponent
