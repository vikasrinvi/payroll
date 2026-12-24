<?php

namespace App\Http\Controllers;

use App\Support\ActivityLogger;
use App\Support\SqlConsole;
use Illuminate\Http\Request;

/** Reports → SQL Query: type a read-only query and see its rows (nothing can be added, changed or deleted). */
class SqlQueryController extends Controller
{
    use \App\Http\Controllers\Concerns\RendersAjax;

    private SqlConsole $console;

    public function __construct(SqlConsole $console)
    {
        $this->console = $console;
    }

    public function index(Request $request)
    {
        return $this->renderPage($request, 'payroll.sql-query', [
            'schema' => $this->console->schema(),
            'maxRows' => SqlConsole::MAX_ROWS,
            'maxSeconds' => SqlConsole::MAX_SECONDS,
        ]);
    }

    /** One chunk of 1,000 rows for the screen; "skip" = rows already shown (Load next). */
    public function run(Request $request)
    {
        $sql = (string) $request->input('sql', '');
        $skip = max(0, (int) $request->input('skip', 0));
        $result = $this->console->run($sql, $skip);
        // Every query run is kept in the Activity Log (who ran what, how many rows); the next chunks are not logged again.
        if ($skip === 0) {
            $this->log($sql, ['rows' => $result['count'], 'more' => $result['more'], 'ms' => $result['ms']]);
        }

        return response()->json($result);
    }

    /** Every row as a CSV file, streamed from MySQL to the browser a row at a time (any number of rows). */
    public function csv(Request $request)
    {
        $sql = $this->console->check((string) $request->input('sql', ''));
        $this->log($sql, ['csv' => true]);

        return response()->streamDownload(function () use ($sql) {
            @set_time_limit(SqlConsole::MAX_EXPORT_SECONDS + 30);
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $written = 0;
            try {
                $this->console->stream($sql, function (array $cells) use ($out, &$written) {
                    fputcsv($out, $cells);
                    // Sent on in chunks, so the download starts at once and memory stays flat.
                    if (++$written % 500 === 0) {
                        fflush($out);
                        flush();
                    }
                });
            } catch (\Illuminate\Validation\ValidationException $e) {
                // Stopped part way (e.g. the time limit): said on the last line of the file.
                fputcsv($out, [collect($e->errors())->flatten()->first()]);
            }
            fclose($out);
        }, 'sql-query-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'X-Accel-Buffering' => 'no']);
    }

    private function log(string $sql, array $meta): void
    {
        app(ActivityLogger::class)->log('reports', 'sql_query', mb_substr(preg_replace('/\s+/', ' ', trim($sql)), 0, 180), [
            'sql' => mb_substr(trim($sql), 0, 2000),
        ] + $meta);
    }
}
