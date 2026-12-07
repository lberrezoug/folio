<?php

namespace App\Support\Backup;

use App\Exceptions\RestoreFailed;
use App\Support\Compliance\FullDataExport;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Loads a portable dump into a database whose tables already exist, then
 * compares the result with the figures recorded in the dump.
 *
 * @phpstan-import-type Dump from ArchiveReader
 */
class DatabaseLoader
{
    private const CHUNK = 100;

    /** @var list<string> columns of the last load that no longer exist, as "table: columns" */
    public array $ignoredColumns = [];

    public function __construct(private PortableDump $dumper) {}

    /**
     * Replaces the content of every dumped table, in foreign key order. Returns the
     * number of rows inserted. The caller disables foreign key constraints.
     *
     * @param  Dump  $dump
     */
    public function load(array $dump, ?string $connection = null): int
    {
        $this->ignoredColumns = [];
        $schema = Schema::connection($connection);
        $missing = array_diff(array_keys($dump['tables']), $schema->getTableListing(schemaQualified: false));

        if ($missing !== []) {
            throw new RestoreFailed(__('console.test_backup_restore.tables_missing', ['tables' => implode(', ', $missing)]));
        }

        $order = $this->insertionOrder(array_keys($dump['tables']), $connection);
        $inserted = 0;

        // Migrations may have seeded rows (settings, registry): the backup is authoritative.
        foreach (array_reverse($order) as $table) {
            DB::connection($connection)->table($table)->delete();
        }

        foreach ($order as $table) {
            $inserted += $this->insertTable($connection, $table, $dump['tables'][$table]);
        }

        return $inserted;
    }

    /**
     * Drops every table, then recreates the database as it was when the dump was
     * made: only the migrations it lists are run.
     *
     * @param  Dump  $dump
     */
    public function rebuild(array $dump): void
    {
        $migrator = app('migrator');
        $files = array_intersect_key(
            $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]),
            array_flip($dump['migrations']),
        );
        ksort($files);

        Schema::dropAllTables();
        $migrator->getRepository()->createRepository();
        $migrator->requireFiles($files);
        $migrator->runPending(array_values($files));
    }

    /**
     * Same number of rows in every table.
     *
     * @param  Dump  $dump
     */
    public function verifyCounts(array $dump, ?string $connection = null): void
    {
        foreach ($dump['counts'] as $table => $expected) {
            $restored = DB::connection($connection)->table($table)->count();

            if ($restored !== (int) $expected) {
                throw new RestoreFailed(__('console.test_backup_restore.row_count_differs', ['table' => $table, 'expected' => $expected, 'restored' => $restored]));
            }
        }
    }

    /**
     * Same amount totals, to the cent. Returns them.
     *
     * @param  Dump  $dump
     * @return array<string, string>
     */
    public function verifyTotals(array $dump, ?string $connection = null): array
    {
        $totals = $this->dumper->totals($connection);

        foreach ($dump['totals'] as $key => $expected) {
            if (($totals[$key] ?? null) !== $expected) {
                throw new RestoreFailed(__('console.test_backup_restore.total_differs', ['key' => $key, 'expected' => $expected, 'restored' => $totals[$key] ?? __('console.test_backup_restore.absent')]));
            }
        }

        return $totals;
    }

    /**
     * Every encrypted field decrypts. Returns the number of values read.
     *
     * @param  Dump  $dump
     */
    public function verifyEncrypted(array $dump, ?string $connection = null): int
    {
        $decrypted = 0;

        foreach ($this->encryptedColumns() as $table => $columns) {
            if (! array_key_exists($table, $dump['tables'])) {
                continue;
            }

            foreach ($columns as $column) {
                // An older database may not have every column yet.
                if (! Schema::connection($connection)->hasColumn($table, $column)) {
                    continue;
                }

                foreach (DB::connection($connection)->table($table)->whereNotNull($column)->orderBy('id')->lazy(self::CHUNK) as $row) {
                    try {
                        Crypt::decryptString((string) ((array) $row)[$column]);
                        $decrypted++;
                    } catch (DecryptException) {
                        throw new RestoreFailed(__('console.test_backup_restore.encrypted_unreadable', ['table' => $table, 'column' => $column, 'id' => ((array) $row)['id']]));
                    }
                }
            }
        }

        return $decrypted;
    }

    /**
     * @param  array{columns: list<string>, rows: list<list<mixed>>}  $data
     */
    private function insertTable(?string $connection, string $table, array $data): int
    {
        $types = [];

        foreach (Schema::connection($connection)->getColumns($table) as $column) {
            $types[(string) $column['name']] = strtolower((string) $column['type_name']);
        }

        $dropped = array_diff($data['columns'], array_keys($types));

        if ($dropped !== []) {
            $this->ignoredColumns[] = $table.': '.implode(', ', $dropped);
        }

        $batch = [];
        $count = 0;

        foreach ($data['rows'] as $values) {
            $row = [];

            foreach ($data['columns'] as $position => $column) {
                if (! isset($types[$column])) {
                    continue;
                }

                $row[$column] = $values[$position] ?? null;
            }

            $batch[] = $row;
            $count++;

            if (count($batch) === self::CHUNK) {
                DB::connection($connection)->table($table)->insert($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            DB::connection($connection)->table($table)->insert($batch);
        }

        return $count;
    }

    /**
     * Topological sort: a table comes after the ones it references.
     *
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function insertionOrder(array $tables, ?string $connection): array
    {
        $dependencies = [];

        foreach ($tables as $table) {
            $dependencies[$table] = array_values(array_intersect(
                array_diff(array_column(Schema::connection($connection)->getForeignKeys($table), 'foreign_table'), [$table]),
                $tables,
            ));
        }

        $order = [];

        while ($dependencies !== []) {
            $ready = array_keys(array_filter($dependencies, fn (array $needs): bool => array_diff($needs, $order) === []));

            if ($ready === []) {
                // Circular dependency: the rest goes through as is, with foreign keys disabled.
                return [...$order, ...array_keys($dependencies)];
            }

            sort($ready);

            foreach ($ready as $table) {
                $order[] = $table;
                unset($dependencies[$table]);
            }
        }

        return $order;
    }

    /**
     * Encrypted columns of each model ("encrypted..." casts), indexed by table.
     *
     * @return array<string, list<string>>
     */
    private function encryptedColumns(): array
    {
        $columns = [];

        foreach ([...array_values(FullDataExport::DATASETS), ...FullDataExport::EXCLUDED_MODELS] as $class) {
            /** @var Model $model */
            $model = new $class;

            foreach ($model->getCasts() as $column => $cast) {
                if (str_starts_with($cast, 'encrypted')) {
                    $columns[$model->getTable()][] = (string) $column;
                }
            }
        }

        return $columns;
    }
}
