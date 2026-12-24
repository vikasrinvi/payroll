<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use \App\Models\Concerns\HasAuditTrail;

    protected $fillable = [
        'key',
        'value',
        'type',
    ];
}
