<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One Settings value of one Employee Category: saved by a user of that category, it applies to that
 * category's users on top of the company settings (App\Repositories\SettingRepository).
 */
class CategorySetting extends Model
{
    protected $fillable = [
        'employee_category_id',
        'key',
        'value',
    ];

    protected $casts = [
        'employee_category_id' => 'integer',
    ];

    public function category()
    {
        return $this->belongsTo(EmployeeCategory::class, 'employee_category_id')->withTrashed();
    }
}
