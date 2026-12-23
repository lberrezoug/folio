<?php

namespace App\Support;

use App\Enums\NumberedDocument;
use App\Settings\DocumentSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Assigns the next number of a document (DEV-2026-001...), with no gap or duplicate.
 *
 * The counter row stays locked until the end of the calling
 * transaction: the caller saves the document in the same transaction, so
 * a cancelled issue gives its number back.
 */
final class DocumentNumberer
{
    /**
     * Attempts of the calling transaction (DB::transaction($callback, self::TRANSACTION_ATTEMPTS)).
     * Actions create the counter row before their transaction (prepare());
     * the attempts remain a safeguard if an issue arrives without it.
     */
    public const TRANSACTION_ATTEMPTS = 5;

    public function __construct(private readonly DocumentSettings $settings) {}

    public function next(NumberedDocument $type): string
    {
        // Calendar year in the application's timezone (Africa/Algiers).
        $year = CarbonImmutable::now()->year;

        return DB::transaction(function () use ($type, $year): string {
            $key = ['type' => $type->value, 'year' => $year];

            // Exclusive lock first. An INSERT IGNORE on an existing row
            // would take a shared lock (InnoDB): two simultaneous issues
            // would each hold theirs while waiting for the exclusive lock -> deadlock.
            $last = $this->lockCounter($key);

            if ($last === null) {
                // First document of the year: concurrent creation, only one insert succeeds.
                DB::table('document_counters')->insertOrIgnore($key + ['last_number' => 0]);
                $last = (int) $this->lockCounter($key);
            }

            $number = $last + 1;

            DB::table('document_counters')->where($key)->update(['last_number' => $number]);

            return sprintf('%s-%d-%03d', $type->prefix($this->settings), $year, $number);
        });
    }

    /**
     * Creates the year's counter row, in autocommit, before the issue
     * transaction. Under MariaDB, simultaneous creations inside transactions
     * ended in deadlock (gap locks); outside a transaction, the insert
     * holds no lock and next() only has to lock the row.
     * To call outside a transaction; no effect if the row already exists. Does nothing inside one:
     * an action called by another that prepared first would take a shared lock here, then wait for
     * the exclusive one in next() -> deadlock between two simultaneous issues.
     */
    public function prepare(NumberedDocument $type): void
    {
        if (DB::transactionLevel() > 0) {
            return;
        }

        DB::table('document_counters')->insertOrIgnore([
            'type' => $type->value,
            'year' => CarbonImmutable::now()->year,
            'last_number' => 0,
        ]);
    }

    /**
     * @param  array{type: string, year: int}  $key
     */
    private function lockCounter(array $key): ?int
    {
        $last = DB::table('document_counters')->where($key)->lockForUpdate()->value('last_number');

        return $last === null ? null : (int) $last;
    }
}
