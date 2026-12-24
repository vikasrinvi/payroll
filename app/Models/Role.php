<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use \App\Models\Concerns\HasAuditTrail;

    /** The group of roles with no Employee Category: they run the whole software (all categories). */
    public const INTERNAL = 'internal';

    public const SUPER_ADMIN = 'super_admin';

    protected $fillable = [
        'code',
        'name',
        'status',
        'employee_category_id',
    ];

    public function category()
    {
        return $this->belongsTo(EmployeeCategory::class, 'employee_category_id')->withTrashed();
    }

    /** A role the software comes with (config payroll_permissions.roles): it can be edited, never removed. */
    public function isDefault(): bool
    {
        return array_key_exists($this->code, config('payroll_permissions.roles', []));
    }

    /** No Employee Category: sees every category. */
    public function isInternal(): bool
    {
        return ! $this->employee_category_id;
    }

    /** "Admin" for an Internal role, "Admin (Field Staff)" for a category's. */
    public function getDisplayLabelAttribute(): string
    {
        return $this->isInternal() ? $this->name : $this->name . ' (' . optional($this->category)->name . ')';
    }

    /** "Internal" or the category's name: the group heading the role is listed under. */
    public function getGroupNameAttribute(): string
    {
        return $this->isInternal() ? 'Internal' : (string) optional($this->category)->name;
    }

    /** "internal" or the category id: the group the role is listed under. */
    public function groupKey(): string
    {
        return $this->isInternal() ? self::INTERNAL : (string) $this->employee_category_id;
    }

    public function permissions()
    {
        return $this->belongsToMany(Permission::class)->withTimestamps();
    }

    public function users()
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    protected $casts = [
        'status' => 'integer',
        'employee_category_id' => 'integer',
    ];
}
