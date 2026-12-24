<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One piece of long work run in the background (see App\Services\BackgroundTaskService). */
class BackgroundTask extends Model
{
    public const QUEUED = 1;
    public const RUNNING = 2;
    public const DONE = 3;
    public const FAILED = 4;

    public const TYPE_PAYROLL_CALCULATE = 'payroll_calculate';
    public const TYPE_PAYROLL_RELEASE_ALL = 'payroll_release_all';
    public const TYPE_PAYROLL_UNTRANSFER_ALL = 'payroll_untransfer_all';
    public const TYPE_PAYSLIPS_PDF = 'payslips_pdf';
    public const TYPE_PAYSHEET_PDF = 'paysheet_pdf';
    public const TYPE_PAYSHEET_CSV = 'paysheet_csv';
    public const TYPE_REPORT_EXPORT = 'report_export';
    public const TYPE_TABLE_EXPORT = 'table_export';
    public const TYPE_IMPORT_TRIAL = 'import_trial';
    public const TYPE_IMPORT_COMMIT = 'import_commit';
    public const TYPE_ATTENDANCE_SHEET = 'attendance_sheet';
    public const TYPE_PAYROLL_SYNC = 'payroll_sync';
    public const TYPE_QUICK_EMPLOYEE = 'quick_employee';
    public const TYPE_QUICK_ATTENDANCE = 'quick_attendance';
    public const TYPE_QUICK_ADJUST = 'quick_adjust';
    public const TYPE_ATTENDANCE_REVERT = 'attendance_revert';

    protected $fillable = [
        'user_id', 'type', 'label', 'status', 'progress', 'message', 'payload', 'file_path', 'file_name', 'started_at', 'finished_at',
    ];

    protected $casts = [
        'status' => 'integer',
        'progress' => 'integer',
        'payload' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::DONE, self::FAILED], true);
    }

    public static function statusLabels(): array
    {
        return [self::QUEUED => 'Waiting', self::RUNNING => 'Running', self::DONE => 'Done', self::FAILED => 'Failed'];
    }

    /** What the screens poll: status, progress, message and where the file is. */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'label' => $this->label,
            'status' => $this->status,
            'status_label' => self::statusLabels()[$this->status] ?? '',
            'finished' => $this->isFinished(),
            'failed' => $this->status === self::FAILED,
            'progress' => $this->progress,
            'message' => $this->message,
            'status_url' => route('tasks.show', $this),
            'file_url' => $this->status === self::DONE && $this->file_path ? route('tasks.file', $this) : null,
            'refresh' => $this->payload['refresh'] ?? null,
        ];
    }
}
