<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollPeriod extends Model
{
    use \App\Models\Concerns\HasAuditTrail;

    protected $fillable = [
        'period_key',
        'start_date',
        'end_date',
        'pay_date',
        'status',
    ];

    protected $casts = [
        'status' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'pay_date' => 'date',
    ];
}
