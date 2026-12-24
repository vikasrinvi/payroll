<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One look setting a user picked for themself (SettingRepository::PERSONAL_KEYS). */
class UserSetting extends Model
{
    protected $fillable = [
        'user_id',
        'key',
        'value',
    ];
}
