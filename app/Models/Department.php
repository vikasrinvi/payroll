<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'status',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }

    protected $casts = [
        'status' => 'integer',
    ];
}
