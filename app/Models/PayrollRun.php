<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollRun extends Model
{
    use \App\Models\Concerns\HasAuditTrail;

    protected $fillable = [
        'payroll_period_id',
        'revision',
        'status',
        'calculated_at',
        'locked_at',
    ];

    protected $casts = [
        'status' => 'integer',
        'calculated_at' => 'datetime',
        'locked_at' => 'datetime',
    ];

    public function period()
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function employees()
    {
        return $this->hasMany(PayrollEmployee::class);
    }
}
