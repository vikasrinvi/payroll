<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, \App\Models\Concerns\HasAuditTrail;

    /** @var array|null [request id, category limit] */
    private $categoryLimitMemo = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name', 'email', 'phone', 'password', 'avatar_path',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function roles()
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    public function employee()
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * @param  string  $roleCode
     */
    public function hasRole($roleCode): bool
    {
        return $this->roles->contains('code', $roleCode);
    }

    /**
     * The Employee Category this user is limited to (their role's category), or null for every category
     * (an Internal role: Super Admin, Admin…). A user with no role sees no category.
     */
    public function categoryLimit(): ?int
    {
        // Asked on every employee query: read once per request (and again after a role change).
        $request = app()->bound('request') ? spl_object_id(app('request')) : 0;
        if ($this->categoryLimitMemo !== null && $this->categoryLimitMemo[0] === $request) {
            return $this->categoryLimitMemo[1];
        }
        $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->get();
        $limit = $roles->isEmpty() ? \App\Support\CategoryAccess::NOTHING : (int) $roles->first()->employee_category_id;
        foreach ($roles as $role) {
            if ($role->isInternal()) {
                $limit = null;
            }
        }
        $this->categoryLimitMemo = [$request, $limit];

        return $limit;
    }

    /** Forgets the remembered roles / category (after this user's role changed). */
    public function forgetAccess(): void
    {
        $this->categoryLimitMemo = null;
        $this->unsetRelation('roles');
    }

    /** Super Admin ("all permissions"): may give any permission to any role. */
    public function hasAllPermissions(): bool
    {
        $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->with('permissions')->get();

        return $roles->contains(function ($role) {
            return $role->isInternal() && $role->permissions->contains('code', '*');
        });
    }

    /** Internal user: no category limit (manages the whole software). */
    public function isInternal(): bool
    {
        return $this->categoryLimit() === null;
    }

    /**
     * @param  string  $permissionCode
     */
    public function canAccess($permissionCode): bool
    {
        $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->with('permissions')->get();
        // Some sections (e.g. Employee Login) stay hidden even for "all permissions" (*)
        // until that exact permission is ticked for a role in Roles & Permissions.
        $explicitOnly = in_array($permissionCode, config('payroll_permissions.explicit_permissions', []), true);
        // Raw SQL / bulk import reach past any category: Internal roles only.
        $internalOnly = in_array($permissionCode, \App\Support\CategoryAccess::INTERNAL_ONLY, true);

        foreach ($roles as $role) {
            if ($internalOnly && ! $role->isInternal()) {
                continue;
            }
            if ($role->permissions->contains('code', $permissionCode)
                || (! $explicitOnly && $role->permissions->contains('code', '*'))) {
                return true;
            }
        }

        return false;
    }
}
