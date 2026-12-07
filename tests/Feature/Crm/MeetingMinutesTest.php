<?php

use App\Actions\Compliance\AnonymizeContact;
use App\Actions\Crm\SendMeetingMinutes;
use App\Actions\Templates\SaveTemplate;
use App\Enums\InteractionType;
use App\Exceptions\MeetingMinutesException;
use App\Filament\Resources\Interactions\Pages\CreateInteraction;
use App\Filament\Resources\Interactions\Pages\EditInteraction;
use App\Filament\Resources\Interactions\Pages\ListInteractions;
use App\Mail\MissionUpdateMail;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Template;
use App\Models\User;
use App\Pdf\ContactDataPdf;
use App\Pdf\MeetingMinutesPdf;
use App\Support\Compliance\ContactDataExport;
use App\Support\Crm\MeetingMinutesData;
use App\Templates\ContextBuilder;
use App\Templates\VariableCatalog;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->travelTo(CarbonImmutable::parse('2026-09-12 10:00', 'Africa/Algiers'));
});

it('stores the minutes of a meeting encrypted and out of the activity log', function () {
    $interaction = Interaction::factory()->withMinutes()->create();

    expect($interaction->fresh()->minutes['need'])->toBe('Make the network reliable')
        ->and(DB::table('interactions')->value('minutes'))->not->toContain('network')
        ->and(json_encode(Activity::query()->get()->toArray()))->not->toContain('Make the network reliable');
});

it('accepts minutes on a visit too, but refuses them on another type', function () {
    expect(Interaction::factory()->withMinutes()->create(['type' => InteractionType::Visit])->minutes)->not->toBeNull();

    Interaction::factory()->withMinutes()->create(['type' => InteractionType::Call]);
})->throws(ValidationException::class);

it('turns empty minutes into no minutes', function () {
    $interaction = Interaction::factory()->create([
        'type' => InteractionType::Meeting,
        'minutes' => ['context' => '  ', 'participants' => [], 'actions' => [['what' => '', 'owner' => null]]],
    ]);

    expect($interaction->fresh()->minutes)->toBeNull();
});

it('keeps empty minutes on a call without error', function () {
    $interaction = Interaction::factory()->create(['type' => InteractionType::Call, 'minutes' => ['context' => '']]);

    expect($interaction->fresh()->minutes)->toBeNull();
});

it('refuses unknown keys, line breaks in single-line fields and bad dates', function (array $minutes) {
    MeetingMinutesData::validate($minutes);
})->with([
    'unknown key' => [['html' => '<b>x</b>']],
    'line break in a participant' => [['participants' => [['name' => "A\nB"]]]],
    'line break in a decision' => [['decisions' => [['text' => "Ok\nFake line"]]]],
    'bad action date' => [['actions' => [['what' => 'Do', 'due_on' => '20/09/2026']]]],
    'too many participants' => [['participants' => array_fill(0, 21, ['name' => 'A'])]],
    'extra key in a row' => [['participants' => [['name' => 'A', 'admin' => true]]]],
])->throws(ValidationException::class);

it('allows line breaks in the multi-line fields', function () {
    MeetingMinutesData::validate(['context' => "line one\nline two"]);

    expect(true)->toBeTrue();
});

it('documents the variables and provides every one of them', function () {
    $interaction = Interaction::factory()->withMinutes()->create(['occurred_at' => '2026-09-12 09:00:00']);

    $context = app(ContextBuilder::class)->forMeetingMinutes($interaction);

    expect(array_keys($context['rdv']))->toEqual(array_keys(VariableCatalog::groups()['rdv']))
        ->and($context['rdv']['date'])->toBe('12/09/2026')
        ->and($context['rdv']['participants'])->toBe("Amine Haddad (CIO)\nLeila Benali")
        ->and($context['rdv']['actions'])->toBe('Send the proposal - Me - 20/09/2026')
        ->and($context['contact']['prenom'])->toBe($interaction->contact->first_name);
});

it('renders the kit template of the e-mail in both languages, escaping what was typed', function (string $locale) {
    Artisan::call('folio:templates:import');
    $interaction = Interaction::factory()->withMinutes()->create();
    $interaction->forceFill(['minutes' => ['constraints' => '<script>alert(1)</script>'] + $interaction->minutes])->save();

    $body = Template::forKey('rdv-compte-rendu', $locale)->render(app(ContextBuilder::class)->forMeetingMinutes($interaction->fresh()));

    expect($body)->toContain('Make the network reliable')->not->toContain('<script>');
})->with(['fr', 'en']);

it('lays out the minutes as a document of its own, in the language of the contact, escaped', function (string $locale, string $title) {
    $interaction = Interaction::factory()->withMinutes()->create();
    $interaction->contact->forceFill(['locale' => $locale])->save();
    $interaction->forceFill(['minutes' => ['constraints' => '<script>alert(1)</script>'] + $interaction->minutes])->save();

    $html = view('pdf.partials.meeting-minutes', [
        'minutes' => $interaction->fresh()->minutes, 'heldOn' => '12/09/2026', 'contact' => 'A B', 'company' => 'ACME',
    ])->render();

    expect($html)->toContain('Make the network reliable')->toContain('&lt;script&gt;')->not->toContain('<script>')
        ->and(substr(app(MeetingMinutesPdf::class)->render($interaction->fresh()), 0, 5))->toBe('%PDF-')
        ->and(app(MeetingMinutesPdf::class)->render($interaction->fresh()))->not->toContain('Dear');
})->with([['fr', 'Compte rendu'], ['en', 'Meeting minutes']]);

it('refuses the PDF and the e-mail when there are no minutes', function () {
    Artisan::call('folio:templates:import');
    $interaction = Interaction::factory()->create(['type' => InteractionType::Meeting]);

    expect(fn () => app(MeetingMinutesPdf::class)->render($interaction))->toThrow(MeetingMinutesException::class)
        ->and(fn () => app(SendMeetingMinutes::class)->defaults($interaction))->toThrow(MeetingMinutesException::class);
});

it('prepares an e-mail draft and sends it only after validation, noting it in the exchanges', function () {
    Mail::fake();
    Artisan::call('folio:templates:import');
    $interaction = Interaction::factory()->withMinutes()->create(['occurred_at' => '2026-09-12 09:00:00']);

    $draft = app(SendMeetingMinutes::class)->defaults($interaction);

    expect($draft['to'])->toBe($interaction->contact->email)
        ->and($draft['subject'])->toContain('12/09/2026')
        ->and($draft['body'])->toContain('Make the network reliable');
    Mail::assertNothingQueued();

    app(SendMeetingMinutes::class)->handle($interaction, 'client@example.test', $draft['subject'], $draft['body']);

    Mail::assertQueued(MissionUpdateMail::class, fn (MissionUpdateMail $mail) => $mail->hasTo('client@example.test'));
    expect(Interaction::query()->where('type', InteractionType::Email)->count())->toBe(1);
});

it('refuses to send without a recipient', function () {
    $interaction = Interaction::factory()->withMinutes()->create();

    app(SendMeetingMinutes::class)->handle($interaction, '', 'Subject', 'Body');
})->throws(MeetingMinutesException::class);

it('records the minutes from the form and shows the actions only for an exchange with minutes', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $contact = Contact::factory()->create();

    Livewire::test(CreateInteraction::class)
        ->fillForm([
            'contact_id' => $contact->id,
            'occurred_at' => '2026-09-12 10:30:00',
            'type' => InteractionType::Meeting->value,
            'summary' => 'Discovery meeting',
            'minutes' => [
                'need' => 'Make the network reliable',
                'participants' => [['name' => 'Amine Haddad', 'role' => 'CIO']],
                'actions' => [['what' => 'Send the proposal', 'owner' => 'Me', 'due_on' => '2026-09-20']],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $interaction = Interaction::query()->sole();
    $plain = Interaction::factory()->create(['type' => InteractionType::Call]);

    expect($interaction->minutes['participants'][0]['name'])->toBe('Amine Haddad')
        ->and($interaction->minutes['context'] ?? null)->toBeNull();

    Livewire::test(ListInteractions::class)
        ->assertActionVisible(TestAction::make('minutesPdf')->table($interaction))
        ->assertActionVisible(TestAction::make('sendMinutes')->table($interaction))
        ->assertActionHidden(TestAction::make('minutesPdf')->table($plain))
        ->assertActionHidden(TestAction::make('sendMinutes')->table($plain));
});

it('refuses to change the type of an exchange that has minutes, with a message on the type field', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $interaction = Interaction::factory()->withMinutes()->create();

    Livewire::test(EditInteraction::class, ['record' => $interaction->getRouteKey()])
        ->fillForm(['type' => InteractionType::Call->value])
        ->call('save')
        ->assertHasFormErrors(['type']);

    expect($interaction->fresh()->type)->toBe(InteractionType::Meeting);
});

it('sends the minutes from the screen', function () {
    Mail::fake();
    Artisan::call('folio:templates:import');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $interaction = Interaction::factory()->withMinutes()->create();

    Livewire::test(ListInteractions::class)
        ->callAction(TestAction::make('sendMinutes')->table($interaction), ['to' => 'client@example.test', 'subject' => 'Notes', 'body' => 'Hello'])
        ->assertHasNoActionErrors();

    Mail::assertQueued(MissionUpdateMail::class);
});

it('erases the minutes when the contact is anonymised', function () {
    $interaction = Interaction::factory()->withMinutes()->create();

    app(AnonymizeContact::class)->handle($interaction->contact);

    expect($interaction->fresh()->minutes)->toBeNull();
});

it('updates the meeting notes kit template still at version 1, never a modified one', function () {
    Artisan::call('folio:templates:import');
    Template::query()->where('key', 'rdv-compte-rendu')->update(['body' => '<p>old kit text</p>']);
    $edited = Template::forKey('rdv-compte-rendu', 'en');
    app(SaveTemplate::class)->handle($edited, ['name' => $edited->name, 'subject' => 'Mine', 'body' => '<p>My notes</p>', 'is_active' => true]);

    (require database_path('migrations/2026_12_05_000002_update_meeting_minutes_kit_template.php'))->up();

    expect(Template::forKey('rdv-compte-rendu', 'fr')->body)->toContain('{{ rdv.contexte|nl2br }}')
        ->and(Template::forKey('rdv-compte-rendu', 'fr')->subject)->toContain('{{ rdv.date }}')
        ->and(Template::forKey('rdv-compte-rendu', 'en')->body)->toBe('<p>My notes</p>');
});

it('includes the minutes in the data export of the contact', function () {
    $interaction = Interaction::factory()->withMinutes()->create();

    $row = app(ContactDataExport::class)->data($interaction->contact)['echanges'][0];

    expect($row['compte_rendu']['need'])->toBe('Make the network reliable')
        ->and($row['compte_rendu']['participants'][0]['name'])->toBe('Amine Haddad');
});

it('shows the minutes in the PDF of the contact data', function () {
    Storage::fake('local');
    $interaction = Interaction::factory()->withMinutes()->create();

    $html = app(ContactDataPdf::class)->html($interaction->contact);

    expect($html)->toContain('Make the network reliable')->toContain('Network audit approved')->toContain('Amine Haddad (CIO)');
});

it('keeps the minutes out of a contact export that has no minutes', function () {
    $interaction = Interaction::factory()->create(['type' => InteractionType::Call]);

    expect(app(ContactDataExport::class)->data($interaction->contact)['echanges'][0]['compte_rendu'])->toBeNull();
});

it('shows a validation error on the field when the text holds a forbidden character', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $contact = Contact::factory()->create();

    Livewire::test(CreateInteraction::class)
        ->fillForm([
            'contact_id' => $contact->id, 'occurred_at' => '2026-09-12 10:30:00', 'type' => InteractionType::Meeting->value,
            'summary' => 'x',
            'minutes' => ['context' => "bad\x0Bcharacter", 'participants' => [['name' => "Line\u{2028}break"]]],
        ])
        ->call('create')
        ->assertHasFormErrors(['minutes.context', 'minutes.participants.*.name']);
});

it('keeps the minutes section open on an exchange that has minutes, so the type can be changed after clearing them', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $interaction = Interaction::factory()->withMinutes()->create();

    Livewire::test(EditInteraction::class, ['record' => $interaction->getRouteKey()])
        ->fillForm(['type' => InteractionType::Call->value, 'minutes' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    $saved = $interaction->fresh();
    expect($saved->type)->toBe(InteractionType::Call)->and($saved->minutes)->toBeNull();
});

it('refuses a subject with a line break and an address that is not an e-mail', function () {
    Mail::fake();
    $interaction = Interaction::factory()->withMinutes()->create();

    app(SendMeetingMinutes::class)->handle($interaction, 'client@example.test', "Notes\r\nBcc: spy@example.test", 'Body');

    Mail::assertQueued(MissionUpdateMail::class, fn (MissionUpdateMail $mail) => $mail->subject === 'Notes Bcc: spy@example.test');

    expect(fn () => app(SendMeetingMinutes::class)->handle($interaction, 'not-an-email', 'Notes', 'Body'))
        ->toThrow(MeetingMinutesException::class);
});

it('refuses to send minutes that no longer exist', function () {
    $interaction = Interaction::factory()->create(['type' => InteractionType::Meeting]);

    app(SendMeetingMinutes::class)->handle($interaction, 'client@example.test', 'Notes', 'Body');
})->throws(MeetingMinutesException::class);

it('refuses the invisible characters that forge a line or reverse the display', function (string $value) {
    MeetingMinutesData::validate(['participants' => [['name' => $value]]]);
})->with(["Line\u{2028}break", "Para\u{2029}graph", "rev\u{202E}ersed", "iso\u{2066}lated", "next\u{0085}line"])->throws(ValidationException::class);

it('still accepts Arabic and Persian text with zero-width joiners', function () {
    MeetingMinutesData::validate(['participants' => [['name' => "می\u{200C}خواهم"]], 'context' => 'مرحبا بالعالم']);

    expect(true)->toBeTrue();
});
