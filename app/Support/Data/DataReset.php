<?php

namespace App\Support\Data;

use App\Settings\DocumentSettings;
use App\Support\Api\ApiAccess;
use App\Support\Backup\ManualBackup;
use App\Support\Backup\Restorer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Erases the business data, its files and the numbering, after a backup.
 * Accounts, settings, templates, document layouts, pipeline stages, the processing register, the
 * activity log and the backups stay. This is the only path that deletes issued
 * documents: the query builder bypasses their immutability on purpose.
 *
 * Every table must appear in one of the three lists (guarded by a test).
 */
class DataReset
{
    /** Prefix of the backup taken just before a reset. */
    public const SAFETY_PREFIX = 'before-reset-';

    public const ERASED = [
        'acceptance_reports', 'api_references', 'api_removals', 'api_task_references', 'api_tokens', 'companies', 'contact_emails', 'contacts', 'contracts', 'credit_notes',
        'document_counters', 'document_versions', 'documents', 'dunning_drafts', 'inbound_requests',
        'interactions', 'intervention_reports', 'invoice_lines', 'invoices', 'mission_checklist_items',
        'mission_sheets', 'mission_tasks', 'missions', 'opportunities', 'payments', 'prepared_missions', 'sales_document_lines', 'sales_documents',
        'time_entries', 'time_sheets',
    ];

    /** Erased only when asked: the catalogue is often worth keeping. */
    public const CATALOGUE = ['services'];

    public const KEPT = [
        'activity_log', 'cache', 'cache_locks', 'document_layout_defaults', 'document_layouts', 'failed_jobs', 'job_batches', 'jobs', 'migrations',
        'password_reset_tokens', 'pipeline_stages', 'processing_activities', 'sessions', 'settings',
        'template_versions', 'templates', 'user_devices', 'user_invitations', 'users',
    ];

    /** Folders of the private disk holding files of the erased data. */
    private const FOLDERS = [
        'acceptance-reports', 'contracts', 'documents', 'exports', 'intervention-reports', 'mission-sheets', 'payment-proofs', 'signed-contracts',
        'signed-quotes', 'time-sheets',
    ];

    public function __construct(private ManualBackup $backup) {}

    public function run(bool $catalogue, string $requestedBy): void
    {
        $wasDown = app()->isDownForMaintenance();
        File::put(Restorer::markerPath(), (string) time());

        try {
            if (! $wasDown) {
                Artisan::call('down', ['--retry' => 60]);
            }

            if (! $this->backup->run(self::SAFETY_PREFIX)) {
                throw new RuntimeException(__('data.reset.safety_failed'));
            }

            $this->erase($catalogue, $requestedBy);
            app(ApiAccess::class)->forgetSeals();
            $this->deleteFiles();
        } finally {
            if (! $wasDown) {
                Artisan::call('up');
            }

            File::delete(Restorer::markerPath());
        }
    }

    private function erase(bool $catalogue, string $requestedBy): void
    {
        $tables = $catalogue ? [...self::ERASED, ...self::CATALOGUE] : self::ERASED;

        Schema::withoutForeignKeyConstraints(function () use ($tables, $requestedBy, $catalogue): void {
            DB::transaction(function () use ($tables, $requestedBy, $catalogue): void {
                // SQLite ignores the switch above inside a transaction.
                if (DB::connection()->getDriverName() === 'sqlite') {
                    DB::statement('PRAGMA defer_foreign_keys = ON');
                }

                foreach ($tables as $table) {
                    DB::table($table)->delete();
                }

                app(ApiAccess::class)->closeInDatabase();

                // Queued e-mails would refer to erased records.
                DB::table('jobs')->where('queue', '!=', 'backups')->delete();

                activity('compliance')
                    ->event('data reset')
                    ->withProperties(['requested_by' => $requestedBy, 'catalogue' => $catalogue])
                    ->log('Remise à zéro des données');
            });
        });
    }

    private function deleteFiles(): void
    {
        $disk = Storage::disk('local');

        foreach (self::FOLDERS as $folder) {
            $disk->deleteDirectory($folder);
        }

        // "terms" holds both the copies sent with quotes and the owner's current file.
        $own = app(DocumentSettings::class)->terms_file_path;
        $disk->delete(array_values(array_filter($disk->allFiles('terms'), fn (string $file): bool => $file !== $own)));
    }
}
