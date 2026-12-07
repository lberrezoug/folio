<?php

use App\Enums\DunningDraftStatus;
use App\Models\Contact;
use App\Models\DunningDraft;
use App\Models\Invoice;
use App\Models\Template;
use App\Settings\DunningSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->artisan('folio:templates:import')->assertSuccessful();
    $this->travelTo(CarbonImmutable::parse('2026-06-01 10:00', 'Africa/Algiers'));
    $this->contact = Contact::factory()->create(['email' => 'client@example.test']);
    // Issued on 2026-06-01, due on 2026-06-11.
    $this->invoice = Invoice::factory()->issued()->create([
        'company_id' => $this->contact->company_id, 'contact_id' => $this->contact->id,
        'total' => '150000.00', 'payment_term_days' => 10,
    ]);
});

function runDunningAt(string $date): void
{
    test()->travelTo(CarbonImmutable::parse("{$date} 00:25", 'Africa/Algiers'));
    test()->artisan('folio:create-dunning-drafts')->assertSuccessful();
}

it('creates nothing before the due date or on the day itself', function () {
    runDunningAt('2026-06-11');

    expect(DunningDraft::query()->count())->toBe(0);
});

it('creates the D+1 draft the day after the due date, without sending anything', function () {
    Mail::fake();

    runDunningAt('2026-06-12');

    $draft = DunningDraft::query()->sole();
    expect($draft->step_days)->toBe(1)
        ->and($draft->status)->toBe(DunningDraftStatus::Draft)
        ->and($draft->recipient)->toBe('client@example.test')
        ->and($draft->body)->toContain($this->invoice->fresh()->number);
    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

it('is idempotent: two runs give a single draft', function () {
    runDunningAt('2026-06-12');
    runDunningAt('2026-06-12');

    expect(DunningDraft::query()->count())->toBe(1);
});

it('moves to the next tier at D+15 then D+30', function () {
    runDunningAt('2026-06-12');
    runDunningAt('2026-06-26');
    runDunningAt('2026-07-11');

    expect(DunningDraft::query()->orderBy('step_days')->pluck('step_days')->all())->toBe([1, 15, 30])
        ->and(DunningDraft::query()->where('step_days', 30)->sole()->channel->value)->toBe('letter');
});

it('discards the lower-tier draft left pending when the next tier is created', function () {
    runDunningAt('2026-06-12');
    runDunningAt('2026-06-26');

    $drafts = DunningDraft::query()->orderBy('step_days')->get();

    expect($drafts->pluck('step_days')->all())->toBe([1, 15])
        ->and($drafts[0]->status)->toBe(DunningDraftStatus::Dismissed)
        ->and($drafts[1]->status)->toBe(DunningDraftStatus::Draft);
});

it('logs the automatic discarding of the lower-tier draft', function () {
    runDunningAt('2026-06-12');
    $first = DunningDraft::query()->sole();
    runDunningAt('2026-06-26');

    $logged = Activity::query()
        ->where('subject_type', $first->getMorphClass())->where('subject_id', $first->id)
        ->latest('id')->first();

    expect($logged)->not->toBeNull()
        ->and($logged->attribute_changes->get('attributes'))->toMatchArray(['status' => 'dismissed']);
});

it('does not touch the pending draft of another invoice', function () {
    $other = Invoice::factory()->issued()->create([
        'company_id' => $this->contact->company_id, 'contact_id' => $this->contact->id,
        'total' => '150000.00', 'payment_term_days' => 60,
    ]);
    $otherDraft = DunningDraft::factory()->for($other)->create(['step_days' => 1]);

    runDunningAt('2026-06-26');

    expect($otherDraft->fresh()->status)->toBe(DunningDraftStatus::Draft);
});

it('does not touch the lower-tier draft already sent', function () {
    runDunningAt('2026-06-12');
    DunningDraft::query()->sole()->forceFill(['status' => DunningDraftStatus::Sent, 'sent_at' => now()])->save();

    runDunningAt('2026-06-26');

    expect(DunningDraft::query()->where('step_days', 1)->sole()->status)->toBe(DunningDraftStatus::Sent)
        ->and(DunningDraft::query()->where('step_days', 15)->sole()->status)->toBe(DunningDraftStatus::Draft);
});

it('only creates the most advanced tier when tiers were skipped', function () {
    runDunningAt('2026-07-01');

    expect(DunningDraft::query()->pluck('step_days')->all())->toBe([15]);
});

it('does not recreate a lower tier when a higher tier already exists', function () {
    DunningDraft::factory()->for($this->invoice)->create(['step_days' => 15]);

    runDunningAt('2026-06-26');
    runDunningAt('2026-06-27');

    expect(DunningDraft::query()->pluck('step_days')->all())->toBe([15]);
});

it('does not chase a settled, draft or not-yet-due invoice', function () {
    $paid = Invoice::factory()->issued()->create(['total' => '1000.00', 'payment_term_days' => 10]);
    $paid->forceFill(['paid_total' => '1000.00', 'status' => 'paid'])->save();
    Invoice::factory()->create(['total' => '1000.00']);
    $this->invoice->forceFill(['paid_total' => '150000.00', 'status' => 'paid'])->save();

    runDunningAt('2026-06-12');

    expect(DunningDraft::query()->count())->toBe(0);
});

it('discards every night the pending drafts of invoices settled since', function () {
    runDunningAt('2026-06-12');
    $this->invoice->forceFill(['paid_total' => '150000.00', 'status' => 'paid'])->save();

    runDunningAt('2026-06-13');

    expect(DunningDraft::query()->sole()->status)->toBe(DunningDraftStatus::Dismissed);
});

it('chases the remaining balance of a partially paid invoice', function () {
    $this->invoice->forceFill(['paid_total' => '50000.00', 'status' => 'partially_paid'])->save();

    runDunningAt('2026-06-12');

    expect(DunningDraft::query()->sole()->body)->toContain('100');
});

it('uses the schedule changed in the settings', function () {
    $settings = app(DunningSettings::class);
    $settings->steps = [['days' => 3, 'template_key' => 'relance-1-j1', 'channel' => 'email']];
    $settings->save();

    runDunningAt('2026-06-12');
    expect(DunningDraft::query()->count())->toBe(0);

    runDunningAt('2026-06-14');
    expect(DunningDraft::query()->sole()->step_days)->toBe(3);
});

it('fails with a message when the tier template is not found', function () {
    Template::query()->where('key', 'relance-1-j1')->delete();
    $this->travelTo(CarbonImmutable::parse('2026-06-12 00:25', 'Africa/Algiers'));

    $this->artisan('folio:create-dunning-drafts')->assertFailed();

    expect(DunningDraft::query()->count())->toBe(0);
});

it('is scheduled every night at 00:25, after the overdue pass', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'folio:create-dunning-drafts'));

    expect($event?->expression)->toBe('25 0 * * *');
});
