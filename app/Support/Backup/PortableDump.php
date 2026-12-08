<?php

namespace App\Support\Backup;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Copy of the database as JSON, engine-independent (MariaDB, SQLite), slipped into
 * each backup. It is used for the restore test on a blank database.
 * Values are raw: encrypted
 * fields stay encrypted and APP_KEY is required to read them back.
 *
 * The file also contains the row count per table, the amount totals
 * and the SHA-256 fingerprint of the backed-up private files: the
 * restore is compared against these values.
 */
final class PortableDump
{
    public const FORMAT = 'folio-dump';

    public const VERSION = 1;

    public const KEY_CHECK = 'folio-restore-check';

    /** Technical tables recreated empty: sessions, cache, queue, migrations. */
    public const EXCLUDED_TABLES = [
        'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs',
        'migrations', 'password_reset_tokens', 'sessions',
    ];

    /** API access tokens: kept out of backups, a restore must never bring a revoked one back. */
    public const TOKEN_TABLE = 'api_tokens';

    /** Amount columns (decimal 14,2) whose sum is checked on restore. */
    public const MONEY_COLUMNS = [
        'credit_notes' => ['amount'],
        'invoices' => ['total', 'paid_total', 'credited_total'],
        'payments' => ['amount'],
        'sales_documents' => ['total'],
    ];

    private const CHUNK = 500;

    /**
     * Writes the dump to $path, line by line to bound memory.
     */
    public function write(string $path, bool $withTokens = false): void
    {
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new RuntimeException("Cannot write the portable dump to {$path}.");
        }

        try {
            $this->put($handle, '{');
            $this->put($handle, '"format":'.$this->encode(self::FORMAT).',');
            $this->put($handle, '"version":'.self::VERSION.',');
            $this->put($handle, '"created_at":'.$this->encode(now()->toIso8601String()).',');
            $this->put($handle, '"driver":'.$this->encode(DB::connection()->getDriverName()).',');
            $this->put($handle, '"key_check":'.$this->encode(Crypt::encryptString(self::KEY_CHECK)).',');
            $this->put($handle, '"migrations":'.$this->encode($this->migrations()).',');

            $counts = [];
            $this->put($handle, '"tables":{');

            foreach ($this->tables($withTokens) as $index => $table) {
                $counts[$table] = $this->writeTable($handle, $table, $index === 0);
            }

            $this->put($handle, '},');
            $this->put($handle, '"counts":'.$this->encode((object) $counts).',');
            $this->put($handle, '"totals":'.$this->encode((object) $this->totals()).',');
            $this->put($handle, '"files":'.$this->encode((object) $this->files()));
            $this->put($handle, '}');
        } finally {
            fclose($handle);
        }
    }

    /**
     * Business tables of the current database, in alphabetical order.
     *
     * @return list<string>
     */
    public function tables(bool $withTokens = false): array
    {
        $excluded = $withTokens ? self::EXCLUDED_TABLES : [...self::EXCLUDED_TABLES, self::TOKEN_TABLE];
        $tables = array_diff(Schema::getTableListing(schemaQualified: false), $excluded);
        sort($tables);

        return array_values(array_unique($tables));
    }

    /**
     * Sums of the amount columns, to the cent, computed without floats.
     *
     * @return array<string, string>
     */
    public function totals(?string $connection = null): array
    {
        $totals = [];

        foreach (self::MONEY_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                // An older database may not have every column yet.
                if (! Schema::connection($connection)->hasColumn($table, $column)) {
                    continue;
                }

                $sum = BigDecimal::zero();

                foreach (DB::connection($connection)->table($table)->orderBy('id')->lazy(self::CHUNK) as $row) {
                    $value = ((array) $row)[$column] ?? null;
                    $sum = $value === null ? $sum : $sum->plus(BigDecimal::of((string) $value));
                }

                $totals["{$table}.{$column}"] = (string) $sum->toScale(2, RoundingMode::HalfUp);
            }
        }

        return $totals;
    }

    /**
     * SHA-256 fingerprint of each backed-up file, indexed by its path in the archive.
     *
     * @return array<string, string>
     */
    public function files(): array
    {
        $relative = rtrim(str_replace('\\', '/', (string) config('backup.backup.source.files.relative_path')), '/').'/';
        $excluded = array_map(
            fn (string $path): string => rtrim(str_replace('\\', '/', $path), '/').'/',
            (array) config('backup.backup.source.files.exclude', []),
        );

        $files = [];

        foreach ((array) config('backup.backup.source.files.include', []) as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', $file->getPathname());

                if (! $file->isFile() || $file->getFilename() === '.gitignore' || $this->isExcluded($path, $excluded)) {
                    continue;
                }

                $name = str_starts_with($path, $relative) ? substr($path, strlen($relative)) : ltrim($path, '/');
                $files[$name] = (string) hash_file('sha256', $file->getPathname());
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @param  resource  $handle
     */
    private function writeTable($handle, string $table, bool $first): int
    {
        $columns = Schema::getColumnListing($table);
        $order = in_array('id', $columns, true) ? 'id' : $columns[0];

        $this->put($handle, ($first ? '' : ',').$this->encode($table).':{"columns":'.$this->encode($columns).',"rows":[');

        $count = 0;

        foreach (DB::table($table)->orderBy($order)->lazy(self::CHUNK) as $row) {
            $values = (array) $row;
            $this->put($handle, ($count === 0 ? '' : ',').$this->encode(array_map(fn (string $column): mixed => $values[$column] ?? null, $columns)));
            $count++;
        }

        $this->put($handle, ']}');

        return $count;
    }

    /**
     * @return list<string>
     */
    private function migrations(): array
    {
        return DB::table('migrations')->orderBy('id')->pluck('migration')->map(fn (mixed $name): string => (string) $name)->all();
    }

    /**
     * @param  list<string>  $excluded
     */
    private function isExcluded(string $path, array $excluded): bool
    {
        foreach ($excluded as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  resource  $handle
     */
    private function put($handle, string $chunk): void
    {
        if (fwrite($handle, $chunk) === false) {
            throw new RuntimeException('Writing of the portable dump was interrupted.');
        }
    }
}
