@foreach($rows as $user)
    @php
        $assignedRole = $user->roles->first();
        $isDefaultAdmin = $user->email === config('payroll_permissions.admin_user.email');
    @endphp
    <tr>
        <td>
            <div class="d-flex align-items-center user-name">
                <div class="avatar me-2">
                    @if($user->avatar_path)
                        <img src="{{ asset($user->avatar_path) }}" class="rounded-circle" alt="Avatar">
                    @else
                        <span class="avatar-initial rounded-circle bg-label-primary">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                    @endif
                </div>
                <div>
                    <span class="emp_name fw-medium d-block">{{ $user->name }}</span>
                    <small class="text-muted">{{ $user->email }}</small>
                </div>
            </div>
        </td>
        <td>
            @if($assignedRole)
                <span class="badge bg-label-primary">{{ $assignedRole->display_label }}</span>
            @else
                <span class="text-muted">No role assigned</span>
            @endif
        </td>
        <td>
            <span class="badge bg-label-{{ $assignedRole ? 'success' : 'secondary' }}">
                {{ $assignedRole ? 'Assigned' : 'Pending Role' }}
            </span>
        </td>
        @include('shared.audit-cell', ['record' => $user])
        <td>
            @if($isDefaultAdmin)
                <span class="badge bg-label-primary">Locked Admin</span>
            @else
                <button type="button" class="btn btn-sm btn-icon btn-label-primary user-role-edit-btn" title="Edit – change the role of this user" aria-label="Edit role"
                    data-action="{{ route('rbac.users.roles.update', $user) }}"
                    data-user-name="{{ $user->name }}"
                    data-role-id="{{ $assignedRole ? $assignedRole->id : '' }}">
                    <i class="ti ti-pencil"></i>
                </button>
            @endif
        </td>
    </tr>
@endforeach
