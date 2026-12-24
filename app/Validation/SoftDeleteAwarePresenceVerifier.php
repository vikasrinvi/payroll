<?php

namespace App\Validation;

use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\DatabasePresenceVerifier;

/**
 * "unique" and "exists" rules ignore deleted (soft-deleted) rows: a deleted department's
 * code can be used again, and a deleted employee cannot be picked in a form.
 */
class SoftDeleteAwarePresenceVerifier extends DatabasePresenceVerifier
{
    private array $softDeletes = [];

    /**
     * @param  string  $table
     */
    protected function table($table)
    {
        $query = parent::table($table);
        $name = preg_replace('/^.*\./', '', (string) $table);
        if (! array_key_exists($name, $this->softDeletes)) {
            $this->softDeletes[$name] = Schema::hasColumn($name, 'deleted_at');
        }

        return $this->softDeletes[$name] ? $query->whereNull($name . '.deleted_at') : $query;
    }
}
