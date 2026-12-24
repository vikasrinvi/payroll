@foreach($rows as $user)
    @php
        $assignedRole = $user->roles->first();
        $isDefaultAdmin = $user->email === config('payroll_permissions.admin_user.email');
        $isMe = (int) $user->id === (int) optional($currentUser)->id;
        $canManage = $tableConfig['can_manage'] ?? false;
        $record = ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'role_group' => $assignedRole ? $assignedRole->groupKey() : '', 'role_id' => $assignedRole ? (string) $assignedRole->id : ''];
    @endphp
    <tr>
        <td>
            <div class="d-flex align-items-center">
                <div class="avatar me-2">
                    @if($user->avatar_path)
                        <img src="{{ asset($user->avatar_path) }}" class="rounded-circle" alt="Avatar">
                    @else
                        <span class="avatar-initial rounded-circle bg-label-primary">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                    @endif
                </div>
                <strong>{{ $user->name }}</strong>
            </div>
        </td>
        <td>{{ $user->email }}@if($user->phone)<div class="small text-muted">{{ $user->phone }}</div>@endif</td>
        <td>
            @if($user->employee)
                <a href="{{ route('employees.history', $user->employee) }}" data-ajax-link>{{ $user->employee->name }}</a>
                <div class="small text-muted">{{ $user->employee->employee_code }}</div>
            @else
                <span class="text-muted">Not an employee</span>
            @endif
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
        <td class="text-end">
            @if($isDefaultAdmin)
                <span class="badge bg-label-primary">Locked Admin</span>
            @elseif($isMe)
                <span class="badge bg-label-secondary" title="Change your own details in My Profile">You</span>
            @else
                <div class="d-flex justify-content-end align-items-center gap-1">
                <form id="user-role-form-{{ $user->id }}" method="POST" action="{{ route('users.roles.update', $user) }}" data-ajax-form class="d-flex justify-content-end gap-2">
                    @csrf
                    @method('PUT')
                    <select name="role_id" class="form-select form-select-sm user-role-select" aria-label="Role of {{ $user->name }}">
                        <option value="">No role</option>
                        {{-- An employee's login: Internal roles or their own category's only. --}}
                        @php($fitGroup = optional($user->employee)->login_group)
                        @foreach($roles->filter(function ($role) use ($fitGroup) { return ! $fitGroup || $role->isInternal() || $role->groupKey() === $fitGroup; })->groupBy(function ($role) { return $role->isInternal() ? 'Internal' : (string) optional($role->category)->name; }) as $groupName => $groupRoles)
                            <optgroup label="{{ $groupName }}">
                                @foreach($groupRoles as $role)
                                    <option value="{{ $role->id }}" @if($assignedRole && $assignedRole->id === $role->id) selected @endif>{{ $role->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-icon btn-primary" type="submit" title="Save – save the role" aria-label="Save role of {{ $user->name }}"><i class="ti ti-device-floppy"></i></button>
                </form>
                @if($canManage)
                    <button type="button" class="btn btn-sm btn-icon js-sheet-edit" title="Edit user"
                        data-modal-id="userModal" data-title="Edit User" data-action="{{ route('users.update', $user) }}"
                        data-record='@json($record)'>
                        <i class="text-primary ti ti-pencil"></i>
                    </button>
                    <form method="POST" action="{{ route('users.destroy', $user) }}" data-ajax-form class="d-inline"
                          data-confirm-title="Remove this user?" data-confirm-button="Yes, remove"
                          data-confirm="{{ $user->name }} will not be able to log in any more.{{ $user->employee ? ' The employee record stays; a new login can be made from Employees.' : '' }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-icon" title="Remove user"><i class="text-danger ti ti-trash"></i></button>
                    </form>
                @endif
                </div>
            @endif
        </td>
    </tr>
@endforeach
