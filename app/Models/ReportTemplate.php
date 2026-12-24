<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportTemplate extends Model
{
    use \App\Models\Concerns\HasAuditTrail;

    protected $fillable = [
        'name',
        'dataset',
        'params',
        'shared',
        'created_by',
    ];

    protected $casts = [
        'params' => 'array',
        'shared' => 'boolean',
    ];

    /** The person who saved it, or an admin (a report saved by someone else would stay for ever otherwise). */
    public function canBeDeletedBy(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id || $user->canAccess('rbac.manage');
    }
}
