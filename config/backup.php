<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;

/*
 * Nightly Folio backup: native database dump, portable
 * JSON dump (App\Listeners\AddPortableDumpToBackup) and private files
 * (payment receipts, signed quotes...). Zip archive encrypted with AES-256,
 * copied to the BACKUP_DISKS disks (backup-sftp in production).
 * Variables: see dist/env.example and docs/deployment.md.
 */

// Uniform separators: on Windows, spatie does not recognize the relative prefix of a mixed path.
$storage = fn (string $path): string => str_replace('/', DIRECTORY_SEPARATOR, storage_path($path));

$disks = array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_DISKS', 'backups')))));

return [

    'backup' => [
        'name' => env('BACKUP_NAME', 'folio'),

        'source' => [
            'files' => [
                'include' => [
                    $storage('app/private'),
                ],

                // Full exports are temporary and already decrypted: never in a backup.
                'exclude' => [
                    $storage('app/private/exports'),
                ],

                'follow_links' => false,

                'ignore_unreadable_directories' => false,

                // Archive paths relative to storage/app: "private/payment-proofs/...".
                'relative_path' => $storage('app'),
            ],

            // Native dump (mysqldump or pg_dump): the reference restore in production.
            'databases' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_DATABASES', (string) env('DB_CONNECTION', 'sqlite')))))),
        ],

        'database_dump_compressor' => null,

        'database_dump_file_timestamp_format' => null,

        'database_dump_filename_base' => 'connection',

        'database_dump_file_extension' => '',

        'destination' => [
            'compression_method' => ZipArchive::CM_DEFAULT,

            'compression_level' => 9,

            'filename_prefix' => 'folio-',

            'disks' => $disks,

            'continue_on_failure' => false,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        // Without a password, the archive would not be encrypted: the portable dump
        // listener then makes the backup fail outside local and test environments.
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),

        // AES-256 enforced: 'default' would silently fall back to weaker encryption.
        'encryption' => 'aes256',

        'verify_backup' => true,

        'tries' => 2,

        'retry_delay' => 60,
    ],

    'notifications' => [
        // An e-mail only when something goes wrong.
        'notifications' => [
            BackupHasFailedNotification::class => ['mail'],
            UnhealthyBackupWasFoundNotification::class => ['mail'],
            CleanupHasFailedNotification::class => ['mail'],
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class => [],
        ],

        'notifiable' => Notifiable::class,

        'mail' => [
            // "?:" and not an env() default: .env.example ships the variable empty,
            // and spatie rejects an empty address at application start.
            'to' => env('BACKUP_NOTIFY_MAIL') ?: env('MAIL_FROM_ADDRESS') ?: 'folio@example.test',

            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'folio@example.test'),
                'name' => env('MAIL_FROM_NAME', 'Folio'),
            ],
        ],

        'slack' => [
            'webhook_url' => '',
            'channel' => null,
            'username' => null,
            'icon' => null,
        ],

        'discord' => [
            'webhook_url' => '',
            'username' => '',
            'avatar_url' => '',
        ],

        'webhook' => [
            'url' => '',
        ],
    ],

    'log_channel' => null,

    'monitor_backups' => [
        [
            'name' => env('BACKUP_NAME', 'folio'),
            'disks' => $disks,
            'health_checks' => [
                MaximumAgeInDays::class => 1,
                MaximumStorageInMegabytes::class => (int) env('BACKUP_MAX_STORAGE_MB', 5000),
            ],
        ],
    ],

    'cleanup' => [
        'strategy' => DefaultStrategy::class,

        // One backup per night: 7 daily, then 4 weekly, then 12 monthly.
        'default_strategy' => [
            'keep_all_backups_for_days' => 7,
            'keep_daily_backups_for_days' => 0,
            'keep_weekly_backups_for_weeks' => 4,
            'keep_monthly_backups_for_months' => 12,
            'keep_yearly_backups_for_years' => 0,
            'delete_oldest_backups_when_using_more_megabytes_than' => (int) env('BACKUP_MAX_STORAGE_MB', 5000),
        ],

        'tries' => 1,

        'retry_delay' => 0,
    ],

];
