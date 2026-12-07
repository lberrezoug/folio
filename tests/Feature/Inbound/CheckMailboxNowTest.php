<?php

use App\Actions\Inbound\FetchInboundMail;
use App\Filament\Resources\InboundRequests\Pages\ListInboundRequests;
use App\Models\InboundRequest;
use App\Models\User;
use App\Settings\InboundMailSettings;
use App\Support\Inbound\InboundMailbox;
use App\Support\Inbound\InboundMessage;
use App\Support\Inbound\PendingInboundMessage;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
    $this->actingAs(User::factory()->withAppAuthentication()->create());
});

function checkNowEnable(): void
{
    app(InboundMailSettings::class)->fill([
        'enabled' => true,
        'use_smtp_account' => false,
        'host' => 'mail.example.dz',
        'username' => 'folio@example.dz',
        'password' => 'secret-imap',
    ])->save();
}

function checkNowMailbox(?Throwable $failure = null): void
{
    app()->instance(InboundMailbox::class, new class($failure) implements InboundMailbox
    {
        public function __construct(private readonly ?Throwable $failure) {}

        public function pending(int $limit): iterable
        {
            if ($this->failure !== null) {
                throw $this->failure;
            }

            yield new PendingInboundMessage(
                new InboundMessage('m1@x', 'x@client.dz', 'Karim', null, 'Devis', 'Bonjour', CarbonImmutable::now(), []),
                fn () => null,
                fn () => null,
            );
        }

        public function check(): string
        {
            return 'ok';
        }
    });
}

it('reads the mailbox on demand', function () {
    checkNowEnable();
    checkNowMailbox();

    Livewire::test(ListInboundRequests::class)
        ->callAction('checkMailbox')
        ->assertNotified(__('inbound.check.done', ['processed' => 1, 'failed' => 0]));

    expect(InboundRequest::query()->count())->toBe(1);
});

it('shows why the mailbox cannot be read', function () {
    checkNowEnable();
    checkNowMailbox(new RuntimeException('Connection refused'));

    Livewire::test(ListInboundRequests::class)
        ->callAction('checkMailbox')
        ->assertNotified(__('inbound.check.failed'));
});

it('does not read the mailbox while another reading is running', function () {
    checkNowEnable();
    checkNowMailbox();
    Cache::lock(FetchInboundMail::LOCK, 60)->get();

    Livewire::test(ListInboundRequests::class)
        ->callAction('checkMailbox')
        ->assertNotified(__('inbound.check.busy'));

    expect(InboundRequest::query()->count())->toBe(0);
});

it('limits repeated clicks', function () {
    checkNowEnable();
    checkNowMailbox();
    $page = Livewire::test(ListInboundRequests::class);

    foreach (range(1, 4) as $try) {
        $page->callAction('checkMailbox');
    }

    $page->callAction('checkMailbox')->assertNotified(__('inbound.check.too_many'));
});

it('says that the mailbox is not read and offers no button', function () {
    Livewire::test(ListInboundRequests::class)
        ->assertSee(__('inbound.check.disabled'))
        ->assertSee(__('inbound.check.open_settings'))
        ->assertActionHidden('checkMailbox');
});

it('shows no warning once the mailbox is read', function () {
    checkNowEnable();

    Livewire::test(ListInboundRequests::class)
        ->assertDontSee(__('inbound.check.disabled'))
        ->assertActionVisible('checkMailbox');
});

it('keeps the server error from an account that cannot open the settings', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->sales()->create());
    checkNowEnable();
    checkNowMailbox(new RuntimeException('Unable to connect to mail.internal.example'));

    Livewire::test(ListInboundRequests::class)
        ->callAction('checkMailbox')
        ->assertNotified(Notification::make()->danger()->title(__('inbound.check.failed'))
            ->body(__('inbound.check.ask_owner'))->persistent());
});
