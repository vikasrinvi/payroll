<?php

namespace App\Repositories;

use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Support\ActivityLogger;
use App\Models\User;
use App\Support\PayrollConstants;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RbacRepository
{
    public function rolesForSheet(?User $manager = null): Collection
    {
        return $this->manageableRoles($manager)->with(['permissions', 'users', 'category'])->orderBy('name')->get();
    }

    /**
     * Roles a manager sees and hands out: all for an Internal user, only their own category's for a
     * category user (Field Staff Admin manages Field Staff roles).
     */
    public function manageableRoles(?User $manager)
    {
        $limit = $manager ? $manager->categoryLimit() : null;

        return Role::query()->when($limit !== null, function ($query) use ($limit) {
            $query->where('employee_category_id', $limit);
        });
    }

    public function canManageRole(?User $manager, Role $role): bool
    {
        $limit = $manager ? $manager->categoryLimit() : null;

        return $limit === null || (int) $role->employee_category_id === $limit;
    }

    /** Groups a manager can put roles in: "internal" => Internal, category id => name. */
    public function roleGroups(?User $manager): array
    {
        $limit = $manager ? $manager->categoryLimit() : null;
        $categories = \App\Models\EmployeeCategory::query()
            ->when($limit !== null, function ($query) use ($limit) {
                $query->whereKey($limit);
            })
            ->orderByDesc('status')->orderBy('name')->pluck('name', 'id')->all();

        return ($limit === null ? [Role::INTERNAL => 'Internal (every category)'] : []) + $categories;
    }

    /**
     * Permissions a manager may tick for a role of this group: only what the manager has (Super Admin:
     * everything), never the Internal-only ones (raw SQL, import) for a category role.
     */
    public function grantablePermissionIds(?User $manager, ?int $categoryId): array
    {
        $everything = ! $manager || $manager->hasAllPermissions();

        return Permission::where('code', '!=', '*')->get()->filter(function (Permission $permission) use ($manager, $categoryId, $everything) {
            if ($categoryId && in_array($permission->code, \App\Support\CategoryAccess::INTERNAL_ONLY, true)) {
                return false;
            }

            return $everything || $manager->canAccess($permission->code);
        })->pluck('id')->map(function ($id) {
            return (int) $id;
        })->values()->all();
    }

    /**
     * Users a manager sees on Users / Roles: all for an Internal user; for a category user, the users of
     * their category's roles and users with no role yet.
     */
    public function scopeManageableUsers($query, ?User $manager): void
    {
        $limit = $manager ? $manager->categoryLimit() : null;
        if ($limit === null) {
            return;
        }
        $query->where(function ($where) use ($limit) {
            $where->whereDoesntHave('roles')->orWhereHas('roles', function ($roles) use ($limit) {
                $roles->where('roles.employee_category_id', $limit);
            });
        });
    }

    /**
     * Validation of a role picked for a user: one the manager hands out. A category user must give one
     * (a user with no role would drop out of their list).
     */
    public function roleIdRules(?User $manager): array
    {
        $limited = $manager && $manager->categoryLimit() !== null;

        return [$limited ? 'required' : 'nullable', 'integer', \Illuminate\Validation\Rule::in($this->manageableRoles($manager)->pluck('id')->all())];
    }

    /** 403 when a category user touches a user outside their category, or their own role. */
    public function assertCanAssign(?User $manager, User $user): void
    {
        if (! $manager || $manager->categoryLimit() === null) {
            return;
        }
        if ((int) $manager->id === (int) $user->id || ! $this->canManageUser($manager, $user)) {
            abort(403, __('messages.rbac.other_category'));
        }
    }

    public function canManageUser(?User $manager, User $user): bool
    {
        if (! $manager || $manager->categoryLimit() === null) {
            return true;
        }
        $query = User::whereKey($user->id);
        $this->scopeManageableUsers($query, $manager);

        return $query->exists();
    }

    public function permissionsForSheet(): Collection
    {
        return Permission::orderBy('code')->get();
    }

    public function activeRoles(?User $manager = null): Collection
    {
        return self::inGroupOrder($this->manageableRoles($manager)->with('category')->where('status', PayrollConstants::STATUS_ACTIVE)->get());
    }

    /** Internal roles first, then each category's (by category name), by name within a group. */
    public static function inGroupOrder(Collection $roles): Collection
    {
        return $roles->sortBy(function (Role $role) {
            return ($role->isInternal() ? '0' : '1' . optional($role->category)->name) . '|' . $role->name;
        }, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Role name with its group, e.g. "Admin (Field Staff)"; Internal roles keep their name. */
    public static function roleLabel(Role $role): string
    {
        return $role->display_label;
    }

    /**
     * The role cards of Roles & Permissions, one section per group: Internal and each Employee Category the
     * manager may see, plus a removed category that still has roles. key => title, description, roles, can_add.
     */
    public function roleSections(?User $manager, Collection $roles): array
    {
        $groups = $this->roleGroups($manager);
        $names = $groups;
        foreach ($roles as $role) {
            if (! array_key_exists($role->groupKey(), $names)) {
                $names[$role->groupKey()] = optional($role->category)->name . ' – removed category';
            }
        }
        $sections = [];
        foreach ($names as $key => $name) {
            $internal = (string) $key === Role::INTERNAL;
            $sections[$key] = [
                'title' => $internal ? 'Internal' : $name,
                'description' => $internal ? 'Runs the whole software: sees every Employee Category.' : 'Sees only ' . $name . ' employees.',
                'roles' => $roles->filter(function (Role $role) use ($key) {
                    return $role->groupKey() === (string) $key;
                })->values(),
                'can_add' => array_key_exists($key, $groups),
            ];
        }

        return $sections;
    }

    /** Active roles for a select: [group name => [id => name]] (Internal first). */
    public function roleOptions(?User $manager = null): array
    {
        return $this->activeRoles($manager)->groupBy(function (Role $role) {
            return $role->isInternal() ? 'Internal' : (string) optional($role->category)->name;
        })->map(function ($roles) {
            return $roles->pluck('name', 'id')->all();
        })->all();
    }

    public function createRole(array $data, ?User $manager = null): Role
    {
        $categoryId = $this->categoryOf($data);
        $role = Role::create(array_merge([
            'code' => $data['code'],
            'name' => $data['name'],
            'status' => $data['status'],
        ], $categoryId ? ['employee_category_id' => $categoryId] : []));
        $this->syncPermissions($role, $this->allowedPermissions($role, $data['permissions'] ?? [], $manager, $categoryId));

        return $role;
    }

    public function updateRole(Role $role, array $data, ?User $manager = null): Role
    {
        $before = $role->employee_category_id;
        $categoryId = array_key_exists('group', $data) ? $this->categoryOf($data) : $before;
        $role->fill(['name' => $data['name'], 'status' => $data['status']]);
        if ((int) $categoryId !== (int) $before) {
            $role->employee_category_id = $categoryId;
        }
        $role->save();
        if ((int) $categoryId !== (int) $before) {
            $names = \App\Models\EmployeeCategory::withTrashed()->whereIn('id', array_filter([$before, $categoryId]))->pluck('name', 'id');
            app(ActivityLogger::class)->extraChanges($role, ['Group' => [$names[$before] ?? 'Internal', $names[$categoryId] ?? 'Internal']]);
        }
        $this->syncPermissions($role, $this->allowedPermissions($role, $data['permissions'] ?? [], $manager, $categoryId));

        return $role;
    }

    /** Soft delete (kept for history); its permission ticks go with it. */
    public function deleteRole(Role $role): void
    {
        DB::transaction(function () use ($role) {
            $role->permissions()->detach();
            $role->delete();
        });
    }

    /** "internal" (or nothing) => null, else the category id. */
    private function categoryOf(array $data): ?int
    {
        $group = (string) ($data['group'] ?? Role::INTERNAL);

        return $group === Role::INTERNAL || $group === '' ? null : (int) $group;
    }

    /**
     * The ticks a manager may give; ticks they cannot give (not theirs, or Internal-only on a category role)
     * stay as they were on the role, so a manager never takes away what they could not see.
     */
    private function allowedPermissions(Role $role, array $ticked, ?User $manager, ?int $categoryId): array
    {
        $grantable = $this->grantablePermissionIds($manager, $categoryId);
        $ticked = array_map('intval', $ticked);
        $keep = $role->exists
            ? array_diff($role->permissions()->pluck('permissions.id')->map(function ($id) {
                return (int) $id;
            })->all(), $grantable)
            : [];
        if ($categoryId) {
            // A category role never keeps an Internal-only permission.
            $internalOnly = Permission::whereIn('code', \App\Support\CategoryAccess::INTERNAL_ONLY)->pluck('id')->map(function ($id) {
                return (int) $id;
            })->all();
            $keep = array_diff($keep, $internalOnly);
        }

        return array_values(array_unique(array_merge(array_intersect($ticked, $grantable), $keep)));
    }

    /** A login user who need not be an employee, with its role. */
    public function createUser(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
            ]);
            $this->syncUserRole($user, $data['role_id'] ?? null);

            return $user;
        });
    }

    /** Name, email, phone and role; the password only when a new one is given. */
    public function updateUser(User $user, array $data): User
    {
        DB::transaction(function () use ($user, $data) {
            $user->fill(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null]);
            if (! empty($data['password'])) {
                $user->password = Hash::make($data['password']);
            }
            $user->save();
            $this->syncUserRole($user, $data['role_id'] ?? null);
        });

        return $user;
    }

    /** Removes the login only: a linked employee stays and can get a new login later. */
    public function deleteUser(User $user): void
    {
        DB::transaction(function () use ($user) {
            \App\Support\CategoryAccess::unlimited(function () use ($user) {
                Employee::where('user_id', $user->id)->update(['user_id' => null]);
            });
            $user->delete();
        });
    }

    /**
     * The group whose roles an employee's own login may have: their Employee Category, or Internal when they
     * have none (or a removed one).
     */
    public static function employeeGroup(?Employee $employee): string
    {
        return $employee ? $employee->login_group : Role::INTERNAL;
    }

    /** Active roles a manager may give this employee's login: only those of the employee's own group. */
    public function loginRoles(Employee $employee, ?User $manager): Collection
    {
        $group = self::employeeGroup($employee);

        return $this->activeRoles($manager)->filter(function (Role $role) use ($group) {
            return $role->groupKey() === $group;
        })->values();
    }

    /**
     * An employee's login never gets another category's role: their own category's, or Internal (an HR or
     * admin person who is also an employee).
     */
    public function assertRoleFitsUser(User $user, ?int $roleId): void
    {
        if (! $roleId) {
            return;
        }
        $employee = \App\Support\CategoryAccess::unlimited(function () use ($user) {
            return Employee::with('category')->where('user_id', $user->id)->first();
        });
        $role = Role::with('category')->find($roleId);
        if (! $employee || ! $role || $role->isInternal() || $role->groupKey() === self::employeeGroup($employee)) {
            return;
        }
        throw \Illuminate\Validation\ValidationException::withMessages(['role_id' => __('messages.rbac.role_not_employee_category', [
            'name' => $employee->name,
            'category' => optional($employee->category)->name ?: __('messages.rbac.no_category'),
        ])]);
    }

    public function syncUserRole(User $user, ?int $roleId): void
    {
        $this->assertRoleFitsUser($user, $roleId);
        $before = $user->roles()->pluck('name')->implode(', ');
        $user->roles()->sync($roleId ? [$roleId] : []);
        $user->forgetAccess();
        app(ActivityLogger::class)->extraChanges($user, ['Role' => [$before ?: '-', $user->roles()->pluck('name')->implode(', ') ?: '-']]);
    }

    /** Gives or takes away the "explicit only" permissions (Employee Login) of a role. */
    public function setExplicitPermissions(Role $role, bool $enable): void
    {
        $ids = Permission::whereIn('code', config('payroll_permissions.explicit_permissions', []))->pluck('id')->all();
        $before = $role->permissions()->pluck('permissions.id')->all();
        $after = $enable ? array_unique(array_merge($before, $ids)) : array_diff($before, $ids);
        $this->syncPermissions($role, array_values($after));
    }

    /** Saves a role's permissions and notes which were given / taken away in the activity log. */
    private function syncPermissions(Role $role, array $permissionIds): void
    {
        // "All permissions" (*) has no tick box in the form: a role that has it keeps it.
        $star = Permission::where('code', '*')->value('id');
        if ($star && $role->permissions()->whereKey($star)->exists()) {
            $permissionIds[] = $star;
        }
        $result = $role->permissions()->sync(array_values(array_unique(array_map('intval', $permissionIds))));
        $names = function (array $ids) {
            return $ids ? Permission::whereIn('id', $ids)->pluck('name')->implode(', ') : '';
        };
        app(ActivityLogger::class)->extraChanges($role, array_filter([
            'Permissions given' => $result['attached'] ? ['', $names($result['attached'])] : null,
            'Permissions taken away' => $result['detached'] ? [$names($result['detached']), ''] : null,
        ]));
    }
}
