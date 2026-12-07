<?php

use App\Enums\SalesDocumentStatus;
use App\Models\SalesDocument;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-16 00:10', 'Africa/Algiers'));
});

it('marks as "expired" sent documents whose validity has passed', function () {
    $overdue = SalesDocument::factory()->issued()->create(['valid_until' => '2026-07-15']);
    $lastDay = SalesDocument::factory()->issued()->create(['valid_until' => '2026-07-16']);
    $draft = SalesDocument::factory()->create();
    $accepted = SalesDocument::factory()->accepted()->create();
    $accepted->forceFill(['valid_until' => '2026-01-01'])->saveQuietly();

    $this->artisan('folio:expire-sales-documents')
        ->expectsOutput('1 document(s) expiré(s).')
        ->assertSuccessful();

    expect($overdue->fresh()->status)->toBe(SalesDocumentStatus::Expired)
        ->and($lastDay->fresh()->status)->toBe(SalesDocumentStatus::Sent)
        ->and($draft->fresh()->status)->toBe(SalesDocumentStatus::Draft)
        ->and($accepted->fresh()->status)->toBe(SalesDocumentStatus::Accepted);
});

it('schedules expiry every night and queue processing every minute', function () {
    $events = collect(app(Schedule::class)->events());
    $find = fn (string $needle): ?Event => $events->first(fn (Event $event): bool => str_contains((string) $event->command, $needle));

    expect($find('folio:expire-sales-documents')?->expression)->toBe('10 0 * * *')
        ->and($find('queue:work')?->expression)->toBe('* * * * *')
        ->and((string) $find('queue:work')?->command)->toContain('--stop-when-empty')
        ->and($find('queue:prune-failed')?->expression)->toBe('20 0 * * *');
});
