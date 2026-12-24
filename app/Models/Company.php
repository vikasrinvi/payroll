<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use \App\Models\Concerns\HasAuditTrail;

    protected $fillable = [
        'code',
        'name',
        'timezone',
        'currency',
        'status',
    ];

    protected $casts = [
        'status' => 'integer',
    ];
}
