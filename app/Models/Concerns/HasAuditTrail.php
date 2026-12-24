<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Who created / last changed / deleted a row (created_by, updated_by, deleted_by -> users.id),
 * and soft delete: deleting only sets deleted_at, the row stays for history.
 * Changes made without a logged-in user (imports, daily jobs) leave the id empty; nothing is shown for them.
 */
trait HasAuditTrail
{
    use SoftDeletes;

    public static function bootHasAuditTrail(): void
    {
        static::creating(function ($model) {
            $id = Auth::id();
            if ($id) {
                $model->created_by = $model->created_by ?: $id;
                $model->updated_by = $id;
            }
        });

        static::updating(function ($model) {
            if ($id = Auth::id()) {
                $model->updated_by = $id;
            }
        });

        static::deleting(function ($model) {
            // Soft delete writes only deleted_at; note who did it first.
            if (! $model->isForceDeleting() && ($id = Auth::id())) {
                $model->newQueryWithoutScopes()->whereKey($model->getKey())->update(['deleted_by' => $id]);
                $model->deleted_by = $id;
                $model->syncOriginalAttribute('deleted_by');
            }
        });

        static::restoring(function ($model) {
            $model->deleted_by = null;
        });
    }

    public function initializeHasAuditTrail(): void
    {
        // The generated "is_live" key column is internal.
        $this->makeHidden('is_live');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public function deleter()
    {
        return $this->belongsTo(User::class, 'deleted_by')->withTrashed();
    }

    /** Name of the user who did it; empty for imports and automatic changes (nothing is shown then). */
    public function auditName(string $relation): string
    {
        $user = $this->{$relation};

        return $user ? $user->name : '';
    }
}
