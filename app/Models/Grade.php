<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Grade of an employee (from the old system: SK, G2, US…). */
class Grade extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    protected $fillable = ['code', 'name', 'status'];

    protected $casts = ['status' => 'integer'];

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }

    public static function forSelect(): array
    {
        // Active first; inactive ones stay listed (marked) so employees who have one keep it.
        return static::orderByDesc('status')->orderBy('name')->get()->mapWithKeys(function ($row) {
            $label = $row->name === $row->code ? $row->code : $row->name . ' (' . $row->code . ')';

            return [$row->id => $label . ($row->status === \App\Support\PayrollConstants::STATUS_ACTIVE ? '' : ' – inactive')];
        })->all();
    }
}
