<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Models\Role;
use App\Models\User;
use App\Repositories\RbacRepository;
use Illuminate\Http\Request;

class RbacController extends Controller
{
    use RendersAjax;

    private RbacRepository $rbac;

    private \App\Repositories\OrganizationRepository $organizationRepository;
    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(RbacRepository $rbac, \App\Repositories\OrganizationRepository $organizationRepository, \App\Tables\TableRegistry $tableRegistry)
    {
        $this->organizationRepository = $organizationRepository;
        $this->tableRegistry = $tableRegistry;
        $this->rbac = $rbac;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'rbac.index', $this->data());
    }

    public function storeRole(Request $request)
    {
        // "Admin" can be a role of several categories: a category role's code starts with the category's.
        $group = (string) $request->input('group', \App\Models\Role::INTERNAL);
        if ($group !== \App\Models\Role::INTERNAL && ($category = $this->organizationRepository->findCategory((int) $group))) {
            $prefix = \Illuminate\Support\Str::slug((string) ($category->code ?: $category->name), '_');
            $code = (string) $request->input('code');
            if ($prefix !== '' && $code !== '' && strpos($code, $prefix . '_') !== 0) {
                $request->merge(['code' => substr($prefix . '_' . $code, 0, 80)]);
            }
        }
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80', new \App\Rules\FieldRule('slug_code'), 'not_in:super_admin', \Illuminate\Validation\Rule::unique('roles', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::activeInactiveOptions())],
            'group' => ['required', 'in:' . implode(',', array_keys($this->rbac->roleGroups($request->user())))],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,id'],
        ]);

        $this->rbac->createRole($data, $request->user());

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.rbac.role_created'),
                'html' => view('rbac.index', $this->data())->render(),
            ]);
        }

        return redirect()->route('rbac.index')->with('status', __('messages.rbac.role_created'));
    }

    public function updateRole(Request $request, Role $role)
    {
        if ($role->code === \App\Models\Role::SUPER_ADMIN) {
            abort(403, __('messages.rbac.super_admin_locked'));
        }
        $this->assertManageableRole($request, $role);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'status' => ['required', \App\Support\PayrollConstants::inRule(\App\Support\PayrollConstants::activeInactiveOptions())],
            'group' => ['sometimes', 'required', 'in:' . implode(',', array_keys($this->rbac->roleGroups($request->user())))],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,id'],
        ]);

        $this->rbac->updateRole($role, $data, $request->user());

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.rbac.role_updated'),
                'html' => view('rbac.index', $this->data())->render(),
            ]);
        }

        return redirect()->route('rbac.index')->with('status', __('messages.rbac.role_updated'));
    }

    /**
     * Removes a role: never a default one (Super Admin, HR Admin…), only one nobody has (change their role
     * first), and a category user only their own category's.
     */
    public function destroyRole(Request $request, Role $role)
    {
        if ($role->isDefault()) {
            abort(403, __('messages.rbac.default_role_locked'));
        }
        $this->assertManageableRole($request, $role);
        $users = $role->users()->count();
        if ($users > 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['role' => __('messages.rbac.role_in_use', ['role' => $role->name, 'count' => $users])]);
        }
        $this->rbac->deleteRole($role);
        $message = __('messages.rbac.role_deleted', ['role' => $role->name]);

        if ($request->ajax()) {
            return response()->json(['message' => $message, 'html' => view('rbac.index', $this->data())->render()]);
        }

        return redirect()->route('rbac.index')->with('status', $message);
    }

    /** Turns the "explicit only" sections (Employee Login) on or off for a role, including Super Admin. */
    public function updateExplicit(Request $request, Role $role)
    {
        $this->assertManageableRole($request, $role);
        $enable = $request->boolean('enable');
        $this->rbac->setExplicitPermissions($role, $enable);
        $message = __($enable ? 'messages.rbac.employee_login_on' : 'messages.rbac.employee_login_off', ['role' => $role->name]);

        if ($request->ajax()) {
            return response()->json(['message' => $message, 'reload' => true]);
        }

        return redirect()->route('rbac.index')->with('status', $message);
    }

    public function updateUserRoles(Request $request, User $user)
    {
        if ($user->email === config('payroll_permissions.admin_user.email')) {
            abort(403, __('messages.rbac.admin_roles_locked'));
        }
        $this->rbac->assertCanAssign($request->user(), $user);

        $data = $request->validate([
            'role_id' => $this->rbac->roleIdRules($request->user()),
        ]);

        $this->rbac->syncUserRole($user, $data['role_id'] ?? null);

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.rbac.user_roles_updated'),
                'html' => view('rbac.index', $this->data())->render(),
            ]);
        }

        return redirect()->route('rbac.index')->with('status', __('messages.rbac.user_roles_updated'));
    }

    /** A category user manages only their own category's roles. */
    private function assertManageableRole(Request $request, Role $role): void
    {
        if (! $this->rbac->canManageRole($request->user(), $role)) {
            abort(403, __('messages.rbac.other_category'));
        }
    }

    private function data(): array
    {
        $manager = request()->user();
        $userTableConfig = config('payroll.tables.rbac_users');
        $userTableConfig['columns'] = config('payroll_columns.' . $userTableConfig['columns_key'], []);

        $roles = $this->rbac->rolesForSheet($manager);

        return [
            'roles' => $roles,
            'roleSections' => $this->rbac->roleSections($manager, $roles),
            'canManageRoles' => $manager->canAccess('rbac.manage'),
            'roleGroups' => $this->rbac->roleGroups($manager),
            'grantable' => [
                'internal' => $this->rbac->grantablePermissionIds($manager, null),
                'category' => $this->rbac->grantablePermissionIds($manager, -1),
            ],
            'permissions' => $this->rbac->permissionsForSheet(),
            'usersTable' => $this->tableRegistry->render('rbac_users', request()),
            'activeRoles' => $this->rbac->activeRoles($manager),
            'roleOptions' => $this->rbac->roleOptions($manager),
            'userTableConfig' => $userTableConfig,
        ];
    }
}
