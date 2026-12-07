<?php

use App\Actions\Missions\SendWeeklyProgress;
use App\Enums\InteractionType;
use App\Mail\MissionUpdateMail;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Mission;
use App\Models\MissionTask;
use App\Models\SalesDocument;
use App\Support\WeeklyProgress;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-18 10:00', 'Africa/Algiers')); // Thursday
    Artisan::call('folio:templates:import');
    (require database_path('migrations/2026_11_04_100080_update_mission_kit_templates.php'))->up();
});

function missionWithContact(string $email = 'amine@exemple.dz'): Mission
{
    $contact = Contact::factory()->create(['first_name' => 'Amine', 'email' => $email]);
    $quote = SalesDocument::factory()->create(['company_id' => $contact->company_id]);

    return Mission::factory()->create(['sales_document_id' => $quote->id, 'contact_id' => $contact->id]);
}

it('lists tasks done over 7 days and upcoming ones by due date', function () {
    $mission = Mission::factory()->create();
    MissionTask::factory()->for($mission)->done('2026-06-16')->create(['title' => 'Inventaire']);
    MissionTask::factory()->for($mission)->done('2026-06-05')->create(['title' => 'Ancienne']);
    MissionTask::factory()->for($mission)->create(['title' => 'Sans échéance']);
    MissionTask::factory()->for($mission)->create(['title' => 'Rapport', 'due_on' => '2026-06-25']);

    $progress = WeeklyProgress::for($mission, CarbonImmutable::today());

    expect($progress->done)->toBe(['Inventaire'])
        ->and($progress->planned)->toBe(['Rapport', 'Sans échéance'])
        ->and($progress->percent)->toBe(50)
        ->and($progress->weekStart->format('d/m/Y'))->toBe('15/06/2026');
});

it('prepares a draft email from the template', function () {
    $mission = missionWithContact();
    MissionTask::factory()->for($mission)->done('2026-06-17')->create(['title' => 'Inventaire du parc']);

    $draft = app(SendWeeklyProgress::class)->defaults($mission->fresh());

    expect($draft['to'])->toBe('amine@exemple.dz')
        ->and($draft['subject'])->toContain('avancement semaine du 15/06/2026')
        ->and($draft['body'])->toContain('Bonjour Amine')->toContain('Inventaire du parc')->toContain('100 %');
});

it('sends the progress update and keeps it in the contact\'s exchanges', function () {
    Mail::fake();
    $mission = missionWithContact();

    app(SendWeeklyProgress::class)->handle($mission, 'amine@exemple.dz', 'Avancement', "Bonjour,\nTout va bien.");

    Mail::assertQueued(MissionUpdateMail::class, fn (MissionUpdateMail $mail): bool => $mail->hasTo('amine@exemple.dz'));
    expect(Interaction::query()->where('contact_id', $mission->contact_id)->where('type', InteractionType::Email->value)->count())->toBe(1);
});
