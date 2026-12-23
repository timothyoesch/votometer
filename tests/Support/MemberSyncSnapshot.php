<?php

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Pdo\Pgsql;
use RuntimeException;

/**
 * Runs a sync once per test process and key, and restores the rows it wrote
 * on later calls (D-109). The rows are taken with COPY inside the running
 * test transaction, so they are exactly what the sync wrote.
 *
 * Only for syncs that start from empty tables: it refuses to cache a sync
 * that changed a table that already had rows, and to restore into a table
 * that is not empty.
 */
final class MemberSyncSnapshot
{
    /** @var array<string, list<array{table: string, columns: string, rows: list<string>, sequences: array<string, string>}>> */
    private static array $snapshots = [];

    public static function run(string $key, Closure $sync): void
    {
        if (isset(self::$snapshots[$key])) {
            self::restore(self::$snapshots[$key]);

            return;
        }

        $before = self::counts();
        $checksums = self::checksums(array_keys(array_filter($before)));

        $sync();

        $after = self::counts();
        $changed = array_keys(array_filter($after, fn (int $count, string $table) => $count !== ($before[$table] ?? 0), ARRAY_FILTER_USE_BOTH));

        foreach ($changed as $table) {
            if (($before[$table] ?? 0) !== 0) {
                throw new RuntimeException("MemberSyncSnapshot: {$table} had rows before the sync; dispatch the job directly.");
            }
        }

        if (self::checksums(array_keys($checksums)) !== $checksums) {
            throw new RuntimeException('MemberSyncSnapshot: the sync changed rows that existed before; dispatch the job directly.');
        }

        self::$snapshots[$key] = array_map(fn (string $table) => [
            'table' => $table,
            'columns' => $columns = self::columns($table),
            'rows' => self::copyTo($table, $columns),
            'sequences' => self::sequences($table),
        ], self::inInsertOrder($changed));
    }

    /**
     * @param  list<array{table: string, columns: string, rows: list<string>, sequences: array<string, string>}>  $snapshot
     */
    private static function restore(array $snapshot): void
    {
        foreach ($snapshot as $entry) {
            if (DB::table($entry['table'])->exists()) {
                throw new RuntimeException("MemberSyncSnapshot: {$entry['table']} is not empty; restore the sync before adding rows.");
            }
        }

        foreach ($snapshot as $entry) {
            self::copyFrom($entry['table'], $entry['columns'], $entry['rows']);

            foreach ($entry['sequences'] as $column => $sequence) {
                // Never move a sequence back: ids stay unique across tests, like after a real sync.
                DB::select("SELECT setval(?, GREATEST((SELECT last_value FROM {$sequence}), (SELECT COALESCE(MAX(\"{$column}\"), 1) FROM \"{$entry['table']}\")))", [$sequence]);
            }
        }
    }

    /**
     * Exact row counts of every table but migrations.
     *
     * @return array<string, int>
     */
    private static function counts(): array
    {
        $tables = array_column(DB::select("SELECT tablename FROM pg_tables WHERE schemaname = current_schema() AND tablename <> 'migrations' ORDER BY tablename"), 'tablename');
        $sql = implode(' UNION ALL ', array_map(fn (string $t) => "SELECT '{$t}' AS t, COUNT(*) AS n FROM \"{$t}\"", $tables));

        return array_map(intval(...), array_column(DB::select($sql), 'n', 't'));
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, string>
     */
    private static function checksums(array $tables): array
    {
        $sums = [];

        foreach ($tables as $table) {
            $sums[$table] = (string) DB::scalar("SELECT md5(string_agg(r::text, '|' ORDER BY r::text)) FROM \"{$table}\" r");
        }

        return $sums;
    }

    /** Columns COPY can write: not generated, not dropped. */
    private static function columns(string $table): string
    {
        $rows = DB::select(
            "SELECT attname FROM pg_attribute WHERE attrelid = ?::regclass AND attnum > 0 AND NOT attisdropped AND attgenerated = '' ORDER BY attnum",
            [$table],
        );

        return implode(',', array_map(fn (object $row) => '"'.$row->attname.'"', $rows));
    }

    /**
     * Column => sequence of serial and identity columns.
     *
     * @return array<string, string>
     */
    private static function sequences(string $table): array
    {
        $rows = DB::select(
            'SELECT attname, pg_get_serial_sequence(?, attname) AS seq FROM pg_attribute WHERE attrelid = ?::regclass AND attnum > 0 AND NOT attisdropped',
            [$table, $table],
        );

        return array_column(array_filter($rows, fn (object $row) => $row->seq !== null), 'seq', 'attname');
    }

    /**
     * Parents before children, by the foreign keys between the tables.
     *
     * @param  list<string>  $tables
     * @return list<string>
     */
    private static function inInsertOrder(array $tables): array
    {
        $parents = array_fill_keys($tables, []);
        $keys = DB::select("SELECT conrelid::regclass::text AS child, confrelid::regclass::text AS parent FROM pg_constraint WHERE contype = 'f'");

        foreach ($keys as $key) {
            $child = trim($key->child, '"');
            $parent = trim($key->parent, '"');

            if ($child !== $parent && isset($parents[$child], $parents[$parent])) {
                $parents[$child][] = $parent;
            }
        }

        $ordered = [];

        while ($parents !== []) {
            $ready = array_keys(array_filter($parents, fn (array $of) => array_diff($of, $ordered) === []));

            if ($ready === []) {
                throw new RuntimeException('MemberSyncSnapshot: foreign key cycle between '.implode(', ', array_keys($parents)));
            }

            sort($ready);
            array_push($ordered, ...$ready);
            $parents = array_diff_key($parents, array_flip($ready));
        }

        return $ordered;
    }

    /**
     * @return list<string>
     */
    private static function copyTo(string $table, string $columns): array
    {
        $rows = self::pdo()->copyToArray("\"{$table}\"", fields: $columns);

        if ($rows === false) {
            throw new RuntimeException("MemberSyncSnapshot: COPY of {$table} failed");
        }

        return array_values($rows);
    }

    /**
     * @param  list<string>  $rows
     */
    private static function copyFrom(string $table, string $columns, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $ok = self::pdo()->copyFromArray("\"{$table}\"", $rows, fields: $columns);

        if ($ok !== true) {
            throw new RuntimeException("MemberSyncSnapshot: restoring {$table} failed");
        }
    }

    private static function pdo(): Pgsql
    {
        $pdo = DB::connection()->getPdo();

        if (! $pdo instanceof Pgsql) {
            throw new RuntimeException('MemberSyncSnapshot needs PostgreSQL');
        }

        return $pdo;
    }
}
