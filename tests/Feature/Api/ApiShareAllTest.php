<?php

use App\Filament\Pages\Settings\ApiPage;
use App\Models\ApiRemoval;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\User;
use App\Settings\ApiSettings;
use App\Support\Api\ApiShareAll;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    apiEnable();
    $this->owner = User::factory()->withAppAuthentication()->create();
    [, $plain] = apiToken(owner: $this->owner);
    $this->plain = $plain;
    $this->names = fn (string $query = ''): array => array_column($this->withToken($plain)->getJson('/api/v1/companies'.$query)->assertOk()->json('data'), 'legal_name');
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

it('is off by default', function () {
    Company::factory()->create();

    expect(app(ApiSettings::class)->share_all)->toBeFalse()->and(($this->names)())->toBe([]);
});

it('shares prospects when turned on, and withdraws them when turned off', function () {
    $prospect = Company::factory()->create(['legal_name' => 'Prospect']);
    $contact = Contact::factory()->for($prospect)->create();
    Company::factory()->create(['legal_name' => 'Hidden', 'api_sharing' => 'never']);
    $client = Company::factory()->create(['legal_name' => 'Client']);
    Invoice::factory()->for($client)->issued()->create();
    $this->travel(1)->hours();
    $since = '?updated_since='.urlencode(now()->toIso8601String());

    app(ApiShareAll::class)->set(true, $this->owner);

    // The records come with the company, although nothing in them changed.
    expect(($this->names)())->toBe(['Prospect', 'Client'])->and(($this->names)($since))->toBe(['Prospect']);
    $this->withToken($this->plain)->getJson('/api/v1/contacts'.$since)->assertJsonPath('data.0.id', $contact->public_id);

    Company::factory()->create(['legal_name' => 'Later']);
    expect(($this->names)())->toContain('Later');

    app(ApiShareAll::class)->set(false, $this->owner);

    expect(($this->names)())->toBe(['Client'])
        ->and(ApiRemoval::query()->where('type', 'company')->pluck('reason', 'public_id')->all())->toHaveKey($prospect->public_id, 'withdrawn')->toHaveCount(2);

    // A withdrawn prospect that becomes a client comes back.
    Invoice::factory()->for($prospect->fresh())->issued()->create();
    expect(($this->names)())->toBe(['Prospect', 'Client'])
        ->and(ApiRemoval::query()->where('public_id', $prospect->public_id)->exists())->toBeFalse();
});

it('is the decision of the owner, with the password, and is logged', function () {
    $this->actingAs($this->owner);

    Livewire::test(ApiPage::class)->callAction('shareAll', ['current_password' => 'wrong'])->assertHasActionErrors(['current_password']);
    expect(app(ApiSettings::class)->refresh()->share_all)->toBeFalse();

    Livewire::test(ApiPage::class)->callAction('shareAll', ['current_password' => 'password'])->assertHasNoActionErrors()
        ->assertSee(__('api.share_all.state'));
    Livewire::test(ApiPage::class)->callAction('shareClients')->assertSee(__('api.share_clients.state'));

    expect(Activity::query()->whereIn('event', ['api shares all', 'api shares clients'])->where('causer_id', $this->owner->id)->count())->toBe(2);
});
