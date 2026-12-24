<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Repositories\ActivityLogRepository;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Admin -> Activity Log: who did what and when, one tab per module. */
class ActivityLogController extends Controller
{
    use RendersAjax;

    /** Tab icons (Tabler). */
    private const ICONS = [
        'employees' => 'ti-users', 'organization' => 'ti-building', 'salary_master' => 'ti-cash', 'attendance' => 'ti-calendar-check',
        'holidays' => 'ti-calendar-event', 'leaves' => 'ti-beach', 'payroll' => 'ti-receipt', 'payroll_setup' => 'ti-math-function',
        'reports' => 'ti-report-analytics', 'users' => 'ti-user-cog', 'settings' => 'ti-settings', 'login' => 'ti-login',
    ];

    private ActivityLogRepository $logs;

    public function __construct(ActivityLogRepository $logs)
    {
        $this->logs = $logs;
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $modules = __('activity.modules');

        $logs = $this->logs->page($filters);
        // Count per tab for the same user / action / date / search filters.
        $counts = $this->logs->countsByModule($filters);

        // Clear also takes the page back to the "All" tab, so a chosen tab counts as a filter too.
        $hasFilters = $filters['module'] !== '' || $filters['user'] || $filters['action'] || $filters['search'] !== '' || $filters['from'] || $filters['to'];

        // Tab / filter / page change: only the table and the tab counts are sent back.
        if ($request->boolean('partial')) {
            return response()->json([
                'html' => view('activity-log.partials.table', compact('logs', 'filters', 'modules'))->render(),
                'counts' => $counts->map(function ($total) {
                    return (int) $total;
                }),
                'all' => (int) $counts->sum(),
                'has_filters' => (bool) $hasFilters,
            ]);
        }

        return $this->renderPage($request, 'activity-log.index', [
            'logs' => $logs,
            'filters' => $filters,
            'modules' => $modules,
            'icons' => self::ICONS,
            'counts' => $counts,
            'actions' => __('activity.actions'),
            'users' => $this->logs->userChoices(),
            'hasFilters' => $hasFilters,
        ]);
    }

    private function filters(Request $request): array
    {
        $date = function ($value) {
            try {
                return $value ? Carbon::createFromFormat('Y-m-d', $value)->toDateString() : null;
            } catch (\Throwable $e) {
                return null;
            }
        };
        $module = (string) $request->input('module', '');

        return [
            'module' => array_key_exists($module, __('activity.modules')) ? $module : '',
            // Several users / actions can be picked.
            'user' => array_values(array_unique(array_filter(array_map('intval', (array) $request->input('user', []))))),
            'action' => array_values(array_intersect(array_keys(__('activity.actions')), array_map('strval', (array) $request->input('action', [])))),
            'from' => $date($request->input('from')),
            'to' => $date($request->input('to')),
            'search' => mb_substr(trim((string) $request->input('search', '')), 0, 100),
            'per_page' => \App\Support\PerPage::resolve($request->input('per_page')),
        ];
    }
}
