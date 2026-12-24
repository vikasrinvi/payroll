<?php

namespace App\View\Composers;

use App\Repositories\AttendanceRepository;
use App\Support\CategoryFilter;
use Carbon\Carbon;
use Illuminate\View\View;

/**
 * Revert Attendance button (attendance.partials.revert-month): per category how many employees can go back and
 * how many are transferred, and the numbers for the categories the page opens on.
 */
class RevertMonthComposer
{
    private AttendanceRepository $attendance;

    public function __construct(AttendanceRepository $attendance)
    {
        $this->attendance = $attendance;
    }

    public function compose(View $view): void
    {
        $user = auth()->user();
        $canRevert = $user && $user->canAccess('attendance.manage');
        $month = (string) ($view->getData()['selectedMonth'] ?? '');
        $revert = $canRevert && $month !== '' ? $this->attendance->revertSummary($month) : [];
        $picked = CategoryFilter::defaultKeys();
        $count = 0;
        $done = 0;
        foreach ($revert as $key => $row) {
            if (! $picked || in_array((string) $key, $picked, true)) {
                $count += $row['revert'];
                $done += $row['transferred'];
            }
        }

        $view->with([
            'canRevert' => $canRevert,
            'revert' => $revert,
            'revertPicked' => $picked,
            'revertCount' => $count,
            'revertDone' => $done,
            'revertMonthName' => $month !== '' ? Carbon::createFromFormat('Y-m', $month)->format('F Y') : '',
        ]);
    }
}
