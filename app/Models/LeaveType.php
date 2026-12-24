<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    use \App\Models\Concerns\HasAuditTrail;
    use \App\Models\Concerns\CompanyWideMaster;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'is_paid',
        'annual_quota',
        'status',
    ];

    protected $casts = [
        'status' => 'integer',
        'is_paid' => 'boolean',
        'annual_quota' => 'decimal:2',
    ];

    /** Loss of pay: unpaid leave, never counted as paid leave. */
    public const LOSS_OF_PAY = 'LOP';

    public const COMP_OFF = 'CO';
    public const EARNED = 'EL';
    // EL above its balance is taken from these, in the order of the leave types.
    public const COVERS_EARNED = ['CL', 'ML'];

    /**
     * Compensatory Off (CO) is left out of every list, form, report and payroll pick while
     * Settings → "Show Compensatory Off" is off. Records that already use it still load
     * through their relations.
     */
    protected static function booted()
    {
        static::addGlobalScope('comp_off', function (\Illuminate\Database\Eloquent\Builder $query) {
            if (! static::compOffEnabled()) {
                $query->where($query->getModel()->getTable() . '.code', '!=', self::COMP_OFF);
            }
        });
    }

    public static function compOffEnabled(): bool
    {
        try {
            return (bool) (int) (app(\App\Repositories\SettingRepository::class)->all()['show_compensatory_off'] ?? 0);
        } catch (\Throwable $e) {
            return true; // settings not available yet (fresh install): hide nothing
        }
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
