<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Models\User;
use App\Repositories\RbacRepository;
use Illuminate\Http\Request;

class UserManagementController extends Controller
{
    use RendersAjax;

    private RbacRepository $rbac;

    private \App\Tables\TableRegistry $tableRegistry;

    public function __construct(RbacRepository $rbac, \App\Tables\TableRegistry $tableRegistry)
    {
        $this->tableRegistry = $tableRegistry;
        $this->rbac = $rbac;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'users.index', $this->data());
    }

    public function updateRoles(Request $request, User $user)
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
                'html' => view('users.index', $this->data())->render(),
            ]);
        }

        return redirect()->route('users.index')->with('status', __('messages.rbac.user_roles_updated'));
    }

    /** A login user who need not be an employee (an employee's login is made from Employees → Create Login). */
    public function store(Request $request)
    {
        $data = $this->validated($request);
        $user = $this->rbac->createUser($data);

        return $this->saved($request, __('messages.users.created', ['name' => $user->name]));
    }

    public function update(Request $request, User $user)
    {
        $this->assertEditable($request, $user);
        $data = $this->validated($request, $user);
        $this->rbac->updateUser($user, $data);

        return $this->saved($request, __('messages.users.updated', ['name' => $user->name]));
    }

    /** Removes the login only: a linked employee stays and can get a new login later. */
    public function destroy(Request $request, User $user)
    {
        $this->assertEditable($request, $user);
        $this->rbac->deleteUser($user);

        return $this->saved($request, __('messages.users.deleted', ['name' => $user->name]));
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120', new \App\Rules\FieldRule('title')],
            'email' => ['required', 'email', 'max:160', \Illuminate\Validation\Rule::unique('users', 'email')->ignore(optional($user)->id)],
            'phone' => ['nullable', 'string', 'max:20', new \App\Rules\FieldRule('mobile')],
            'role_id' => $this->rbac->roleIdRules($request->user()),
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:100', 'confirmed'],
        ]);
    }

    /** The main admin and your own login are changed from My Profile, never from here. */
    private function assertEditable(Request $request, User $user): void
    {
        if ($user->email === config('payroll_permissions.admin_user.email')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['user' => __('messages.rbac.admin_roles_locked')]);
        }
        if ((int) $user->id === (int) $request->user()->id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['user' => __('messages.users.not_self')]);
        }
        $this->rbac->assertCanAssign($request->user(), $user);
        // A category user edits or removes only users of their own category (one with no role yet is given a
        // role first, from the role list).
        $limit = $request->user()->categoryLimit();
        if ($limit !== null && $user->categoryLimit() !== $limit) {
            abort(403, __('messages.rbac.other_category'));
        }
    }

    private function saved(Request $request, string $message)
    {
        if ($request->ajax()) {
            return response()->json(['message' => $message, 'html' => view('users.index', $this->data())->render()]);
        }

        return redirect()->route('users.index')->with('status', $message);
    }

    private function data(): array
    {
        return [
            'usersTable' => $this->tableRegistry->render('users', request()),
            'roles' => $this->rbac->activeRoles(request()->user()),
            'roleOptions' => $this->rbac->roleOptions(request()->user()),
            'roleGroups' => $this->rbac->roleGroups(request()->user()),
            'canManageUsers' => request()->user()->canAccess('users.manage'),
        ];
    }
}
