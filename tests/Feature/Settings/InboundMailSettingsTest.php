<?php

use App\Filament\Pages\Settings\ManageInboundMail;
use App\Models\User;
use App\Settings\InboundMailSettings;
use App\Settings\MailSettings;
use App\Support\Inbound\InboundMailbox;
use App\Support\Inbound\InboundMessage;
use App\Support\Inbound\InboundMessageParser;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('opens the page to the owner and refuses it to the accountant', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create())->get(ManageInboundMail::getUrl())->assertOk();
    $this->actingAs(User::factory()->accountant()->withAppAuthentication()->create())->get(ManageInboundMail::getUrl())->assertForbidden();
});

it('reuses the SMTP account by default (same folio@ mailbox)', function () {
    app(MailSettings::class)->fill(['host' => 'mail.example.dz', 'username' => 'folio@example.dz', 'password' => 'smtp-pass', 'from_address' => 'folio@example.dz'])->save();
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageInboundMail::class)
        ->fillForm(['enabled' => true, 'use_smtp_account' => true, 'host' => '', 'current_password' => 'password'])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(InboundMailSettings::class)->refresh();
    expect($settings->isConfigured())->toBeTrue()
        ->and($settings->credentials())->toBe(['host' => 'mail.example.dz', 'username' => 'folio@example.dz', 'password' => 'smtp-pass']);
});

it('encrypts its own password, never shows it again and keeps it if empty', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());
    $form = ['enabled' => true, 'use_smtp_account' => false, 'host' => 'imap.example.dz', 'port' => 993,
        'username' => 'boite@example.dz', 'password' => 'Imap-Secret-1', 'folder' => 'INBOX', 'processed_folder' => 'Folio-Traite', 'current_password' => 'password'];

    Livewire::test(ManageInboundMail::class)->fillForm($form)->call('save')->assertHasNoFormErrors();

    $raw = DB::table('settings')->where('group', 'inbound_mail')->where('name', 'password')->value('payload');
    expect((string) $raw)->not->toContain('Imap-Secret-1');

    Livewire::test(ManageInboundMail::class)
        ->assertSchemaStateSet(['password' => null])
        ->fillForm([...$form, 'password' => ''])->call('save')->assertHasNoFormErrors();

    expect(app(InboundMailSettings::class)->refresh()->password)->toBe('Imap-Secret-1');
});

it('requires the login password', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageInboundMail::class)
        ->fillForm(['enabled' => true, 'current_password' => 'mauvais'])
        ->call('save')
        ->assertHasFormErrors(['current_password']);
});

it('tests the mailbox connection', function () {
    app(InboundMailSettings::class)->fill(['enabled' => true, 'use_smtp_account' => false, 'host' => 'imap.example.dz', 'username' => 'u@example.dz', 'password' => 'p'])->save();
    app()->instance(InboundMailbox::class, new class implements InboundMailbox
    {
        public function pending(int $limit): iterable
        {
            return [];
        }

        public function check(): string
        {
            return 'Connexion réussie : dossier INBOX.';
        }
    });
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageInboundMail::class)
        ->callAction(TestAction::make('testConnection'))
        ->assertNotified('Connexion réussie : dossier INBOX.');
});

it('saves the declared forms and passes them to message reading', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    Livewire::test(ManageInboundMail::class)
        ->fillForm([
            'enabled' => false,
            'use_smtp_account' => true,
            'form_sources' => [['name' => 'Site principal', 'sender' => 'contact@site.dz', 'subject' => 'Demande', 'labels' => 'Projet = message']],
            'current_password' => 'password',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $parsed = app(InboundMessageParser::class)->parse(new InboundMessage(
        messageId: '<x@y>', fromEmail: 'contact@site.dz', fromName: '', replyToEmail: 'v@exemple.dz',
        subject: 'Demande de contact', text: 'Projet : Refonte', receivedAt: CarbonImmutable::now(),
    ));

    expect($parsed->sourceName)->toBe('Site principal')
        ->and($parsed->body)->toBe('Refonte');
});
