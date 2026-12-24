<?php

namespace App\Http\Controllers;

use App\Tables\TableRegistry;
use Illuminate\Http\Request;

/** Rows and CSV download for every server-side list (search / filter / sort / page in the database). */
class ServerTableController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondsWithTask;

    private TableRegistry $tables;

    private \App\Services\BackgroundTaskService $backgroundTaskService;

    public function __construct(TableRegistry $tables, \App\Services\BackgroundTaskService $backgroundTaskService)
    {
        $this->backgroundTaskService = $backgroundTaskService;
        $this->tables = $tables;
    }

    public function rows(Request $request, string $table)
    {
        $definition = $this->tables->make($table);
        abort_unless($request->user()->canAccess($definition->permission()), 403, __('messages.auth.no_permission'));

        $result = $definition->render($request->query());

        return response()->json([
            'html' => view('shared.server-table-body', ['table' => $result])->render(),
            'query' => $result['query'],
            'total' => $result['rows']->total(),
        ]);
    }

    public function export(Request $request, string $table)
    {
        $definition = $this->tables->make($table);
        abort_unless($request->user()->canAccess($definition->permission()), 403, __('messages.auth.no_permission'));

        // Made in the background, read and written a chunk at a time; the page downloads it when it is ready.
        $task = $this->backgroundTaskService->start($request->user(), \App\Models\BackgroundTask::TYPE_TABLE_EXPORT,
            __('messages.tasks.label_csv', ['title' => $definition->config()['title'] ?? $table]), \App\Jobs\TableCsvExportJob::class,
            ['table' => $table, 'input' => $request->query()]);

        return $this->taskResponse($request, $task);
    }
}
