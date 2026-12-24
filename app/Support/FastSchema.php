<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Schema::create() in ONE statement.
 *
 * Laravel creates the table and then adds every index and foreign key with its own
 * ALTER TABLE. MySQL syncs each DDL statement to disk, so a table with 5 indexes and
 * 4 foreign keys costs 10 slow statements. Here the indexes and foreign keys are put
 * inside the CREATE TABLE, so a table costs one statement on any server.
 *
 * Write the table exactly as for Schema::create(); other databases use Schema::create().
 */
class FastSchema
{
    public static function create(string $table, Closure $callback): void
    {
        $connection = Schema::getConnection();
        if ($connection->getDriverName() !== 'mysql') {
            Schema::create($table, $callback);

            return;
        }

        // Same order as Schema::create(): the create command first, then the table definition.
        $blueprint = new Blueprint($table, null, $connection->getTablePrefix());
        $blueprint->create();
        $callback($blueprint);
        $statements = $blueprint->toSql($connection, $connection->getSchemaGrammar());

        $create = null;
        $alterPrefix = 'alter table ' . $connection->getSchemaGrammar()->wrapTable($blueprint) . ' add ';
        $inline = [];
        $separate = [];
        foreach ($statements as $sql) {
            if ($create === null && strncmp($sql, 'create table ', 13) === 0) {
                $create = $sql;
                continue;
            }
            $definition = strncmp($sql, $alterPrefix, strlen($alterPrefix)) === 0 ? substr($sql, strlen($alterPrefix)) : null;
            if ($definition !== null && preg_match('/^(index|unique|primary key|fulltext|spatial index|constraint) /', $definition)) {
                $inline[] = $definition;
            } else {
                $separate[] = $sql;
            }
        }

        if ($create === null) {
            throw new \RuntimeException("No create table statement for $table.");
        }
        if ($inline) {
            $end = self::columnListEnd($create);
            $create = substr($create, 0, $end) . ', ' . implode(', ', $inline) . substr($create, $end);
        }

        DB::statement($create);
        foreach ($separate as $sql) {
            DB::statement($sql);
        }
    }

    /** Position of the ")" that closes the column list of "create table `x` (...)". */
    private static function columnListEnd(string $sql): int
    {
        $depth = 0;
        $quote = null;
        for ($i = strpos($sql, '('), $length = strlen($sql); $i < $length; $i++) {
            $char = $sql[$i];
            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
            } elseif ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')' && --$depth === 0) {
                return $i;
            }
        }

        throw new \RuntimeException('Could not read the column list of: ' . $sql);
    }
}
