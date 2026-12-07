<?php

use App\Support\Backup\Restorer;
use App\Support\Compliance\FullDataExport;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Shared hosting: no permanent worker. The scheduler (cron every
// minute) empties the queue (e-mails) then stops before the next minute.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();

// Backups requested from the settings page, in the background so that a long
// archive delays neither e-mails nor the other tasks.
Schedule::command('queue:work backups --stop-when-empty --tries=1 --timeout=1800')
    ->everyMinute()
    ->withoutOverlapping(35)
    ->runInBackground();

// A restore whose process was killed must not leave Folio in maintenance mode.
Schedule::call(fn () => app(Restorer::class)->recover())
    ->everyMinute()
    ->name('folio:recover-restore')
    ->evenInMaintenanceMode();

// Failed jobs (encrypted) are only kept for a week, long enough for a diagnosis.
Schedule::command('queue:prune-failed --hours=168')->dailyAt('00:20');
// Inbound requests (website form, e-mails to folio@): mailbox read every 5 minutes;
// ignored, spam and automatic requests deleted after 30 days (law 18-07).
Schedule::command('folio:inbound:fetch')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('folio:inbound:prune')->dailyAt('00:35');

Schedule::command('folio:expire-sales-documents')->dailyAt('00:10');

Schedule::command('folio:refresh-overdue-invoices')->dailyAt('00:15');

// After the overdue transition: reminder drafts to approve, nothing is sent.
Schedule::command('folio:create-dunning-drafts')->dailyAt('00:25')->withoutOverlapping();

// Law 18-07: flags prospects with no exchange for the retention period.
Schedule::command('folio:flag-dormant-prospects')->dailyAt('00:30')->withoutOverlapping();

// Encrypted backups (spatie/laravel-backup), after the midnight tasks: first
// prune according to the 7/4/12 retention, back up, then check that the
// latest archive is under a day old (e-mail otherwise). A failure also sends an e-mail.
Schedule::command('backup:clean')->dailyAt('01:00')->withoutOverlapping();

Schedule::command('backup:run')->dailyAt('01:30')->withoutOverlapping();

Schedule::command('backup:monitor')->dailyAt('02:30')->withoutOverlapping();

// A full export contains clear data: an archive that was not downloaded
// does not stay more than an hour on the private disk.
Schedule::call(fn () => app(FullDataExport::class)->pruneExpired())
    ->hourlyAt(5)
    ->name('folio:prune-data-exports');
