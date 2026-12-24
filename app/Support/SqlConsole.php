<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reports → SQL Query: one read-only query (SELECT / WITH / EXPLAIN / DESCRIBE / SHOW TABLES…) at a time.
 *
 * Three locks keep it from changing anything: the text is checked here (one statement, no write or
 * locking words, no login / system tables), it runs on the "report_sql" connection whose every
 * transaction is READ ONLY (MySQL refuses a write), and it has a time limit and a row limit.
 * That connection is a Laravel one (config/database.php) to the same database, kept apart so its
 * read-only setting never touches the app's own connection; rows are streamed, so a huge result
 * costs no memory. Only users whose role has payroll_reports.sql reach it; 30 runs a minute at most.
 */
class SqlConsole
{
    public const CONNECTION = 'report_sql';
    public const MAX_ROWS = 1000;
    public const MAX_SECONDS = 15;
    /** The CSV download reads every row, so it may take longer. */
    public const MAX_EXPORT_SECONDS = 120;
    public const MAX_LENGTH = 10000;
    /** A longer value (e.g. a JSON column) is cut in the result. */
    public const MAX_CELL = 1000;

    /** How a query may start. */
    private const STARTS = '/^\s*(SELECT|WITH|EXPLAIN|DESCRIBE|DESC|SHOW\s+(FULL\s+)?(TABLES|COLUMNS|FIELDS|INDEX|INDEXES|KEYS))\b/i';

    /** Words that write, lock, wait or reach the server's files; refused anywhere outside quotes. */
    private const BLOCKED_WORDS = ['INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'UPSERT', 'MERGE', 'DROP', 'ALTER', 'CREATE', 'TRUNCATE',
        'RENAME', 'GRANT', 'REVOKE', 'LOCK', 'UNLOCK', 'CALL', 'DO', 'HANDLER', 'LOAD', 'INTO', 'OUTFILE', 'DUMPFILE', 'SET',
        'SLEEP', 'BENCHMARK', 'GET_LOCK', 'RELEASE_LOCK', 'LOAD_FILE', 'SHUTDOWN', 'KILL', 'FLUSH', 'RESET', 'PURGE',
        'INSTALL', 'UNINSTALL', 'PREPARE', 'EXECUTE', 'DEALLOCATE', 'START', 'COMMIT', 'ROLLBACK', 'SAVEPOINT', 'ANALYZE',
        'OPTIMIZE', 'REPAIR', 'CHECKSUM', 'CACHE', 'SHARE'];

    /** Tables with logins, passwords, sessions and queued work, and MySQL's own schemas: never readable here. */
    public const BLOCKED_TABLES = ['users', 'password_resets', 'password_reset_tokens', 'sessions', 'personal_access_tokens',
        'jobs', 'failed_jobs', 'job_batches', 'cache', 'cache_locks', 'migrations', 'mysql', 'information_schema',
        'performance_schema', 'sys'];

    /** The cleaned query, or a ValidationException saying why it cannot run. */
    public function check(string $sql): string
    {
        $sql = trim($sql);
        // One trailing ";" is fine; any other ";" would be a second statement.
        $sql = rtrim(preg_replace('/;\s*$/', '', $sql));
        if ($sql === '') {
            $this->refuse(__('reports.sql.empty'));
        }
        if (mb_strlen($sql) > self::MAX_LENGTH) {
            $this->refuse(__('reports.sql.too_long', ['max' => self::MAX_LENGTH]));
        }

        // Text in quotes is left out of the checks (a name like 'Update Pending' is fine); `names` are kept.
        $bare = preg_replace(["/'(?:[^'\\\\]|\\\\.|'')*'/s", '/"(?:[^"\\\\]|\\\\.|"")*"/s'], " '' ", $sql);
        if (preg_match('/\/\*|--|#/', $bare)) {
            $this->refuse(__('reports.sql.no_comments'));
        }
        if (strpos($bare, ';') !== false) {
            $this->refuse(__('reports.sql.one_statement'));
        }
        if (! preg_match(self::STARTS, $bare)) {
            $this->refuse(__('reports.sql.only_read'));
        }
        $words = str_replace('`', '', $bare);
        foreach (self::BLOCKED_WORDS as $word) {
            if (preg_match('/\b' . $word . '\b/i', $words)) {
                $this->refuse(__('reports.sql.blocked_word', ['word' => $word]));
            }
        }
        foreach (self::BLOCKED_TABLES as $table) {
            if (preg_match('/(?<![\w$])' . preg_quote($table, '/') . '(?![\w$])/i', $words)) {
                $this->refuse(__('reports.sql.blocked_table', ['table' => $table]));
            }
        }

        return $sql;
    }

    /**
     * One chunk of a checked query for the screen: ['columns', 'rows', 'from', 'count', 'more', 'ms'].
     * Rows $skip + 1 … $skip + MAX_ROWS ("Load next" asks for the next chunk); "more" says rows are left.
     */
    public function run(string $sql, int $skip = 0): array
    {
        $skip = max(0, $skip);
        $columns = [];
        $rows = [];
        $more = false;
        $seen = 0;
        $started = microtime(true);
        $this->each($sql, self::MAX_SECONDS, function (array $names) use (&$columns) {
            $columns = $names;
        }, function (array $row) use (&$rows, &$more, &$seen, $skip) {
            if ($seen++ < $skip) {
                return true;
            }
            if (count($rows) >= self::MAX_ROWS) {
                $more = true;

                return false;
            }
            $rows[] = array_map(function ($value) {
                return is_string($value) && mb_strlen($value) > self::MAX_CELL ? mb_substr($value, 0, self::MAX_CELL) . '…' : $value;
            }, $row);

            return true;
        });

        return [
            'columns' => $columns,
            'rows' => $rows,
            'from' => $skip + 1,
            'count' => count($rows),
            'more' => $more,
            'ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    }

    /**
     * Every row of a checked query, one at a time, for the CSV download: $write(array $cells) gets the
     * column names first, then each row in full. Nothing is held in memory; at most MAX_EXPORT_SECONDS.
     * Returns the number of rows written.
     */
    public function stream(string $sql, callable $write): int
    {
        $count = 0;
        $this->each($sql, self::MAX_EXPORT_SECONDS, $write, function (array $row) use ($write, &$count) {
            $write($row);
            $count++;

            return true;
        });

        return $count;
    }

    /**
     * Runs a checked query on the read-only connection and hands each row to $onRow (return false to stop);
     * $onColumns gets the column names first. Rows come from MySQL one by one (not buffered).
     */
    private function each(string $sql, int $seconds, callable $onColumns, callable $onRow): void
    {
        $sql = $this->check($sql);
        $pdo = DB::connection(self::CONNECTION)->getPdo();
        // Again on every run (the connection may have been reused): read-only, and a SELECT is stopped after the limit.
        $pdo->exec('SET SESSION TRANSACTION READ ONLY');
        $pdo->exec('SET SESSION max_execution_time = ' . ($seconds * 1000));

        $statement = null;
        try {
            $statement = $pdo->prepare($sql);
            $statement->execute();
            $columns = [];
            for ($i = 0; $i < $statement->columnCount(); $i++) {
                $columns[] = (string) ($statement->getColumnMeta($i)['name'] ?? ('column_' . ($i + 1)));
            }
            $onColumns($columns);
            while (($row = $statement->fetch(\PDO::FETCH_NUM)) !== false) {
                $row = array_map(function ($value) {
                    return $value === null || is_scalar($value) ? $value : (string) $value;
                }, $row);
                if ($onRow($row) === false) {
                    break;
                }
            }
            // The rest of a long result is skipped (the time limit stops a slow one).
            $statement->closeCursor();
        } catch (\PDOException $e) {
            if ($statement) {
                $statement->closeCursor();
            }
            $this->refuse(__('reports.sql.failed', ['error' => $this->shortError($e)]));
        }
    }

    /** Tables and their columns that can be queried here (the login / system ones left out). */
    public function schema(): array
    {
        $database = DB::connection(self::CONNECTION)->getDatabaseName();
        $columns = DB::connection(self::CONNECTION)->table('information_schema.columns')
            ->where('table_schema', $database)
            ->orderBy('table_name')->orderBy('ordinal_position')
            ->get(['table_name as t', 'column_name as c', 'data_type as d']);

        return $columns->reject(function ($column) {
            return in_array(strtolower($column->t), self::BLOCKED_TABLES, true);
        })->groupBy('t')->map(function ($group) {
            return $group->map(function ($column) {
                return ['name' => $column->c, 'type' => $column->d];
            })->values()->all();
        })->all();
    }

    private function shortError(\PDOException $e): string
    {
        $message = $e->errorInfo[2] ?? $e->getMessage();

        return mb_substr(preg_replace('/\s+/', ' ', (string) $message), 0, 300);
    }

    private function refuse(string $message): void
    {
        throw ValidationException::withMessages(['sql' => $message]);
    }
}
