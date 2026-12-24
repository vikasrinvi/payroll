<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Models\ReportTemplate;
use App\Reports\ReportEngine;
use App\Repositories\ReportTemplateRepository;
use App\Support\PayrollConstants;
use Illuminate\Http\Request;

class PayrollReportController extends Controller
{
    use RendersAjax, \App\Http\Controllers\Concerns\RespondsWithTask;

    private ReportEngine $engine;
    private ReportTemplateRepository $templates;

    private \App\Services\BackgroundTaskService $backgroundTaskService;
    private \App\Support\ActivityLogger $activityLogger;

    public function __construct(ReportEngine $engine, ReportTemplateRepository $templates, \App\Services\BackgroundTaskService $backgroundTaskService, \App\Support\ActivityLogger $activityLogger)
    {
        $this->backgroundTaskService = $backgroundTaskService;
        $this->activityLogger = $activityLogger;
        $this->engine = $engine;
        $this->templates = $templates;
    }

    public function index(Request $request)
    {
        $input = $request->query();
        $activeQuick = null;
        $activeTemplate = null;
        $quickKey = (string) $request->query('quick');
        if ($quickKey !== '' && $quick = ($this->quickReports()[$quickKey] ?? null)) {
            $input = $quick['params'] + ['title' => $quick['name']];
            $activeQuick = $quickKey;
        } elseif ($request->query('template') && $template = $this->visibleTemplates($request)->firstWhere('id', (int) $request->query('template'))) {
            $input = $template->params + ['title' => $template->name];
            $activeTemplate = $template;
        } elseif (! $request->has('run') && ! $request->has('categories')) {
            // A fresh report opens on the default category; ready-made and saved reports keep their own filters.
            $input['categories'] = \App\Support\CategoryFilter::defaultKeys();
        }

        $params = $this->engine->normalize($input);
        $autoRun = $request->has('quick') || $request->has('template') || $request->has('run');

        return $this->renderPage($request, 'payroll.reports', [
            'params' => $params,
            'defaults' => $this->engine->normalize([]),
            'autoRun' => $autoRun,
            'activeQuick' => $activeQuick,
            'activeTemplate' => $activeTemplate,
            'datasets' => collect($this->engine->datasets())->map->meta()->all(),
            'quickReports' => $this->quickReports(),
            'templates' => $this->visibleTemplates($request),
        ] + $this->templates->filterOptions() + [
            'operators' => ReportEngine::OPERATORS,
            'perPageOptions' => ReportEngine::PER_PAGE,
            'result' => $autoRun ? $this->engine->run($params) : null,
            'paysheet' => $autoRun && $params['layout'] === 'paysheet' ? $this->paysheetView($params) : null,
        ]);
    }

    /** Salary Register shown as a Paysheet (Show as → Paysheet), as HTML. */
    private function paysheetView(array $params): string
    {
        return view('payroll.reports-paysheet', $this->engine->paysheet($params) + ['params' => $params])->render();
    }

    public function preview(Request $request)
    {
        $params = $this->engine->normalize($request->all());
        if ($params['layout'] === 'paysheet') {
            $html = $this->paysheetView($params);
            $this->activityLogger->logOnce('reports', 'report_run', ($params['title'] ?: $this->engine->dataset($params['dataset'])->label()) . ' (Paysheet)', [
                'filters' => implode(' · ', $this->engine->describe($params, $this->engine->dataset($params['dataset']))),
            ]);

            return response()->json(['html' => $html, 'rows' => null]);
        }
        $result = $this->engine->run($params);
        $this->activityLogger->logOnce('reports', 'report_run', $result['title'], $this->activityMeta($result));

        return response()->json([
            'html' => view('payroll.reports-result', ['result' => $result])->render(),
            'rows' => $result['row_count'],
        ]);
    }

    /** Download Excel / CSV / PDF: made in the background; the page is told when it is ready and downloads it. */
    public function export(Request $request)
    {
        $params = $this->engine->normalize($request->all());
        $formats = $params['layout'] === 'paysheet' ? ['pdf', 'xlsx', 'xlsx_flat'] : ['pdf', 'xlsx'];
        $format = in_array($request->query('format'), $formats, true) ? $request->query('format') : 'csv';
        $title = $params['title'] ?: $this->engine->dataset($params['dataset'])->label();
        $task = $this->backgroundTaskService->start($request->user(), \App\Models\BackgroundTask::TYPE_REPORT_EXPORT,
            __('messages.tasks.label_report', ['title' => $title, 'format' => $format === 'xlsx' ? 'Excel' : strtoupper($format)]), \App\Jobs\ReportExportJob::class,
            ['params' => $params, 'format' => $format, 'paper' => $request->query('paper'), 'orientation' => in_array($request->query('orientation'), ['landscape', 'portrait'], true) ? $request->query('orientation') : 'auto',
                // Paysheet layout: the columns / lines ticked and the order sorted on the sheet (as on the Paysheet page).
                'cols' => mb_substr((string) $request->query('cols', ''), 0, 500),
                'hide' => mb_substr((string) $request->query('hide', ''), 0, 500),
                'sort' => mb_substr((string) $request->query('sort', ''), 0, 60)]);

        // view=1 (the report's Print and "Copy link"): the PDF opens in the browser's PDF viewer instead of downloading.
        return $this->taskResponse($request, $task, $request->boolean('view'));
    }

    public function storeTemplate(Request $request)
    {
        $data = $request->validate([
            'template_name' => ['required', 'string', 'max:120'],
            'shared' => ['nullable', 'boolean'],
        ], [
            'template_name.required' => __('reports.name_required'),
        ]);

        $params = $this->engine->normalize($request->except(['template_name', 'shared', '_token', 'page']));
        unset($params['page']);
        $params['title'] = $data['template_name'];

        $template = $this->templates->create($request->user(), $data['template_name'], $params, (bool) ($data['shared'] ?? true));

        return response()->json([
            'message' => __('reports.saved', ['name' => $template->name]),
            'templates' => view('payroll.reports-templates', ['templates' => $this->visibleTemplates($request)])->render(),
        ]);
    }

    public function destroyTemplate(Request $request, ReportTemplate $template)
    {
        abort_unless($template->canBeDeletedBy($request->user()), 403, __('reports.delete_forbidden'));
        $this->templates->delete($template);

        return response()->json([
            'message' => __('reports.deleted'),
            'templates' => view('payroll.reports-templates', ['templates' => $this->visibleTemplates($request)])->render(),
        ]);
    }

    /** What the activity log keeps about a report: its filters in words and how many records it had. */
    private function activityMeta(array $result): array
    {
        return [
            'filters' => implode(' · ', $result['summary']),
            'records' => $result['row_count'],
            'columns' => implode(', ', array_column($result['columns'], 'label')),
        ];
    }

    private function visibleTemplates(Request $request)
    {
        return $this->templates->visibleTo($request->user());
    }

    /** Ready-made reports; the bonus report only while bonus is switched on. */
    private function quickReports(): array
    {
        $reports = config('payroll_reports.quick_reports', []);
        if (! config('payroll.payroll_rules.bonus.enabled')) {
            unset($reports[\App\Reports\Datasets\BonusPlanDataset::KEY]);
        }

        return $reports;
    }
}
