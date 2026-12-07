<?php

use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;

it('backs up private files without temporary exports', function () {
    $files = config('backup.backup.source.files');

    expect($files['include'])->toBe([str_replace('/', DIRECTORY_SEPARATOR, storage_path('app/private'))])
        ->and($files['exclude'])->toContain(str_replace('/', DIRECTORY_SEPARATOR, storage_path('app/private/exports')))
        ->and($files['relative_path'])->toBe(str_replace('/', DIRECTORY_SEPARATOR, storage_path('app')));
});

it('encrypts the archive with AES-256 using the .env password', function () {
    expect(config('backup.backup.encryption'))->toBe('aes256')
        ->and(config('backup.backup.password'))->toBe(env('BACKUP_ARCHIVE_PASSWORD'));
});

it('keeps 7 daily, 4 weekly and 12 monthly backups', function () {
    expect(config('backup.cleanup.default_strategy'))->toMatchArray([
        'keep_all_backups_for_days' => 7,
        'keep_daily_backups_for_days' => 0,
        'keep_weekly_backups_for_weeks' => 4,
        'keep_monthly_backups_for_months' => 12,
        'keep_yearly_backups_for_years' => 0,
    ]);
});

it('alerts by e-mail on failure only', function () {
    $notifications = config('backup.notifications.notifications');

    expect($notifications[BackupHasFailedNotification::class])->toBe(['mail'])
        ->and($notifications[UnhealthyBackupWasFoundNotification::class])->toBe(['mail'])
        ->and($notifications[CleanupHasFailedNotification::class])->toBe(['mail'])
        ->and($notifications[BackupWasSuccessfulNotification::class])->toBe([]);
});

it('monitors the freshness of the latest backup on the same disks', function () {
    $monitor = config('backup.monitor_backups.0');

    expect($monitor['disks'])->toBe(config('backup.backup.destination.disks'))
        ->and($monitor['health_checks'][MaximumAgeInDays::class])->toBe(1);
});

it('declares a private SFTP disk configured by the .env', function () {
    $disk = config('filesystems.disks.backup-sftp');

    expect($disk['driver'])->toBe('sftp')
        ->and($disk['visibility'])->toBe('private')
        ->and($disk)->toHaveKeys(['host', 'username', 'privateKey', 'passphrase', 'password', 'root', 'port']);
});

it('stores local backups outside the backed-up private folder', function () {
    expect(config('filesystems.disks.backups.root'))->toBe(storage_path('app/backups'));
});

it('falls back to the sender for the alert address when BACKUP_NOTIFY_MAIL is empty', function () {
    // .env.example ships "BACKUP_NOTIFY_MAIL=": an empty string, which spatie rejects at boot.
    $_ENV['BACKUP_NOTIFY_MAIL'] = $_SERVER['BACKUP_NOTIFY_MAIL'] = '';
    putenv('BACKUP_NOTIFY_MAIL=');

    try {
        $config = require config_path('backup.php');
    } finally {
        unset($_ENV['BACKUP_NOTIFY_MAIL'], $_SERVER['BACKUP_NOTIFY_MAIL']);
        putenv('BACKUP_NOTIFY_MAIL');
    }

    expect($config['notifications']['mail']['to'])->toBe($config['notifications']['mail']['from']['address'])
        ->and(filter_var($config['notifications']['mail']['to'], FILTER_VALIDATE_EMAIL))->not->toBeFalse();
});
