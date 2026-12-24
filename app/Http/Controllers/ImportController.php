<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RendersAjax;
use App\Services\LegacyPayrollImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Admin → Import Old Data: upload the old payroll CSVs, see a trial report, then import.
 * Uploads wait in storage/app/imports/upload-<token> between the trial and the import.
 */
class ImportController extends Controller
{
    use RendersAjax;

    private const SESSION_KEY = 'legacy_import_token';

    // Form field => file name the importer expects.
    private const UPLOADS = [
        'emp_mast' => 'EMP_MAST.csv',
        'designation' => 'DESIGNATION.csv',
        'emprate_mast' => 'EMPRATE_MAST.csv',
        'department' => 'DEPARTMENT.csv',
    ];

    private LegacyPayrollImporter $importer;

    private \App\Repositories\BackgroundTaskRepository $backgroundTaskRepository;
    private \App\Services\BackgroundTaskService $backgroundTaskService;

    public function __construct(LegacyPayrollImporter $importer, \App\Repositories\BackgroundTaskRepository $backgroundTaskRepository, \App\Services\BackgroundTaskService $backgroundTaskService)
    {
        $this->backgroundTaskRepository = $backgroundTaskRepository;
        $this->backgroundTaskService = $backgroundTaskService;
        $this->importer = $importer;
    }

    public function index(Request $request)
    {
        // Back from a finished trial / import (?task=…): its result.
        $task = $request->query('task') ? $this->backgroundTaskRepository->find((int) $request->query('task')) : null;
        if ($task && (int) $task->user_id === (int) $request->user()->id && $task->isFinished()) {
            return $this->showTask($request, $task);
        }

        return $this->renderPage($request, 'imports.index', ['result' => null]);
    }

    /** Saves the uploaded files and runs a trial (nothing is saved). Any one file is enough. */
    public function preview(Request $request)
    {
        $file = ['file', 'mimes:csv,txt', 'max:20480'];
        $request->validate([
            'emp_mast' => array_merge(['required_without_all:designation,emprate_mast'], $file),
            'designation' => array_merge(['required_without_all:emp_mast,emprate_mast'], $file),
            'emprate_mast' => array_merge(['required_without_all:emp_mast,designation'], $file),
            'department' => array_merge(['nullable'], $file),
        ], [], [
            'emp_mast' => 'EMP_MAST.csv',
            'designation' => 'DESIGNATION.csv',
            'emprate_mast' => 'EMPRATE_MAST.csv',
            'department' => 'DEPARTMENT.csv',
        ]);

        $this->removeOldUploads();
        $token = Str::random(24);
        $folder = $this->folder($token);
        File::ensureDirectoryExists($folder);
        foreach (self::UPLOADS as $field => $name) {
            if ($request->hasFile($field)) {
                $request->file($field)->move($folder, $name);
            }
        }
        $request->session()->put(self::SESSION_KEY, $token);

        return $this->startImport($request, $folder, $token, false);
    }

    /** Imports the files checked in the trial. */
    public function commit(Request $request)
    {
        $token = (string) $request->session()->get(self::SESSION_KEY, '');
        if ($token === '' || ! hash_equals($token, (string) $request->input('token')) || ! is_dir($this->folder($token))) {
            return response()->json(['message' => __('messages.imports.expired')], 422);
        }

        return $this->startImport($request, $this->folder($token), $token, true);
    }

    /**
     * The trial / import runs in the background; when it is done the page is loaded again with its
     * result (?task=…). Quick enough to be done already (or the "sync" queue): the result at once.
     */
    private function startImport(Request $request, string $folder, string $token, bool $commit)
    {
        $task = $this->backgroundTaskService->start($request->user(),
            $commit ? \App\Models\BackgroundTask::TYPE_IMPORT_COMMIT : \App\Models\BackgroundTask::TYPE_IMPORT_TRIAL,
            __($commit ? 'messages.tasks.label_import' : 'messages.tasks.label_import_trial'), \App\Jobs\LegacyImportJob::class,
            ['folder' => $folder, 'commit' => $commit, 'token' => $token]);
        $task->update(['payload' => $task->fresh()->payload + ['refresh' => route('imports.index', ['task' => $task->id])]]);
        $task->refresh();

        if ($task->isFinished()) {
            return $this->showTask($request, $task);
        }
        if ($request->ajax()) {
            return response()->json(['message' => __('messages.tasks.started', ['label' => $task->label]), 'task' => $task->toClient()]);
        }

        return redirect()->route('imports.index');
    }

    /** The result kept with a finished trial / import. */
    private function showTask(Request $request, \App\Models\BackgroundTask $task)
    {
        $result = $task->payload['result'] ?? ['ok' => false, 'error' => $task->message, 'commit' => false, 'counts' => [], 'summary' => [], 'issue_count' => 0, 'report_name' => null];
        $token = $task->payload['token'] ?? null;
        if ($result['ok'] && $result['commit']) {
            $request->session()->forget(self::SESSION_KEY);
            $token = null;
        }

        return $this->show($request, $result, $token);
    }

    /** Row-by-row list of what was left blank / skipped. */
    public function report(string $file)
    {
        abort_unless(preg_match('/^legacy-import-\d{8}-\d{6}(-trial)?\.csv$/', $file), 404);
        $path = storage_path('app/imports/' . $file);
        abort_unless(is_file($path), 404);

        return response()->download($path, $file, ['Content-Type' => 'text/csv']);
    }

    private function show(Request $request, array $result, ?string $token)
    {
        $data = ['result' => $result + ['token' => $token]];

        if ($request->ajax() && $request->isMethod('post')) {
            if (! $result['ok']) {
                return response()->json(['message' => $result['error']], 422);
            }

            return response()->json([
                'html' => view('imports.index', $data)->render(),
                'message' => __($result['commit'] ? 'messages.imports.saved' : 'messages.imports.checked'),
            ]);
        }

        return $this->renderPage($request, 'imports.index', $data);
    }

    private function folder(string $token): string
    {
        return storage_path('app/imports/upload-' . $token);
    }

    /** Uploads left from trials that were never imported (older than a day). */
    private function removeOldUploads(): void
    {
        foreach (File::glob(storage_path('app/imports/upload-*')) as $dir) {
            if (is_dir($dir) && filemtime($dir) < now()->subDay()->getTimestamp()) {
                File::deleteDirectory($dir);
            }
        }
    }
}
