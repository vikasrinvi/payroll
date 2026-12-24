<?php

namespace App\Tables;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Login users with their role (Users page). The RBAC page uses RbacUsersTable with its own row layout. */
class UsersTable extends ServerTable
{
    public function key(): string
    {
        return 'users';
    }

    public function permission(): string
    {
        return 'users.view';
    }

    protected function query(): Builder
    {
        $query = User::query()->with(['roles.category', 'employee.category']);
        // A category user sees their category's users (and users with no role yet).
        app(\App\Repositories\RbacRepository::class)->scopeManageableUsers($query, auth()->user());

        return $query;
    }

    public function rowsView(): string
    {
        return 'users.partials.rows';
    }

    public function config(): array
    {
        $config = parent::config();
        // Add / edit / remove only for users.manage; others just assign roles.
        $canManage = (bool) optional(auth()->user())->canAccess('users.manage');
        $config['features']['add'] = $canManage;
        $config['can_manage'] = $canManage;

        return $config;
    }

    protected function sorts(): array
    {
        return [
            'user' => 'name',
            'email' => 'email',
            'employee' => '(select min(employees.employee_code) from employees where employees.user_id = users.id)',
            'role' => '(select min(roles.name) from roles join role_user on role_user.role_id = roles.id where role_user.user_id = users.id)',
            'status' => '(select count(*) from role_user where role_user.user_id = users.id)',
        ];
    }

    protected function searchColumns(): array
    {
        return ['name', 'email', 'phone', 'roles.name', 'employee.employee_code', 'employee.name'];
    }

    public function filters(): array
    {
        $roles = app(\App\Repositories\RbacRepository::class)->manageableRoles(auth()->user())->with('category')->orderBy('name')->get();

        return ['role' => ['label' => 'Role', 'options' => ['none' => 'No role'] + $roles->mapWithKeys(function (Role $role) {
            return [$role->id => \App\Repositories\RbacRepository::roleLabel($role)];
        })->all()]];
    }

    protected function applyFilter(Builder $query, string $name, array $values): void
    {
        if ($name !== 'role') {
            return;
        }
        $roleIds = array_map('intval', array_diff($values, ['none']));
        // "No role" and chosen roles together: users matching any of them.
        $query->where(function (Builder $match) use ($values, $roleIds) {
            if (in_array('none', $values, true)) {
                $match->orWhereDoesntHave('roles');
            }
            if ($roleIds) {
                $match->orWhereHas('roles', function ($roles) use ($roleIds) {
                    $roles->whereIn('roles.id', $roleIds);
                });
            }
        });
    }

    public function viewData(Collection $rows): array
    {
        return ['roles' => \App\Repositories\RbacRepository::inGroupOrder(
            app(\App\Repositories\RbacRepository::class)->manageableRoles(auth()->user())->with('category')->get()
        )];
    }

    public function csvColumns(): array
    {
        return [
            'Name' => function ($u) { return $u->name; },
            'Email' => function ($u) { return $u->email; },
            'Employee' => function ($u) { return $u->employee ? $u->employee->employee_code . ' - ' . $u->employee->name : ''; },
            'Role' => function ($u) { return $u->roles->first() ? \App\Repositories\RbacRepository::roleLabel($u->roles->first()) : 'No role'; },
        ];
    }
}
