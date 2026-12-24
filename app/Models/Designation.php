<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Designation extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    protected $fillable = [
        'company_id',
        'code',
        'title',
        'status',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    protected $casts = [
        'status' => 'integer',
    ];
}
