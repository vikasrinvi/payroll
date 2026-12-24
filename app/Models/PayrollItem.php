<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollItem extends Model
{
    use \App\Models\Concerns\HasAuditTrail;

    protected $fillable = [
        'payroll_employee_id',
        'component_name',
        'component_type',
        'amount',
        'meta',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'meta' => 'array',
    ];
}
