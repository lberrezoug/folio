<?php

use App\Enums\ApiAbility;
use App\Enums\Role;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Mission;
use App\Models\SalesDocument;
use App\Models\User;
use App\Support\Api\ApiTokens;
use Illuminate\Support\Facades\File;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Helpers.php';

beforeEach(function () {
    apiEnable();
});

afterEach(fn () => File::delete(config('folio.api.seal_path')));

const API_ROUTES = ['/api/v1/status', '/api/v1/companies', '/api/v1/contacts', '/api/v1/contracts', '/api/v1/missions', '/api/v1/quotes', '/api/v1/invoices', '/api/v1/payments', '/api/v1/credit-notes', '/api/v1/deletions'];

it('is disabled by default and then answers 404 everywhere, token or not', function () {
    [, $plain] = apiToken();
    apiEnable(false);

    foreach ([...API_ROUTES, '/api', '/api/v1', '/api/v1/unknown'] as $url) {
        $this->getJson($url)->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->withToken($plain)->getJson($url)->assertNotFound();
    }

    $this->postJson('/api/v1/companies')->assertNotFound();
});

it('answers errors in JSON, never with a redirect to the sign-in page', function () {
    $this->get('/api/v1/status')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    $this->get('/api/nothing/here')->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('refuses a missing or a wrong token on every route', function () {
    // More routes than refused attempts allowed in a minute.
    config(['folio.api.failures_per_minute' => 100]);
    apiToken();

    foreach (API_ROUTES as $url) {
        $this->getJson($url)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
    }

    $this->withToken('folio_'.str_repeat('a', 48))->getJson('/api/v1/status')->assertUnauthorized();
});

it('accepts the token in the Authorization header only', function () {
    [, $plain] = apiToken();

    $this->getJson('/api/v1/status?token='.$plain.'&access_token='.$plain.'&api_token='.$plain)->assertUnauthorized();
    $this->withToken($plain)->getJson('/api/v1/status')->assertOk();
});

it('refuses an expired token', function () {
    [, $plain] = apiToken(days: 30);

    $this->travel(31)->days();

    $this->withToken($plain)->getJson('/api/v1/status')->assertUnauthorized();
});

it('refuses a revoked token', function () {
    [$token, $plain] = apiToken();
    $this->withToken($plain)->getJson('/api/v1/status')->assertOk();

    app(ApiTokens::class)->revoke($token, $token->creator);

    $this->withToken($plain)->getJson('/api/v1/status')->assertUnauthorized();
});

it('refuses a revoked token even when its database row comes back as it was', function () {
    [$token, $plain] = apiToken();
    $row = (array) DB::table('api_tokens')->where('id', $token->id)->first();
    app(ApiTokens::class)->revoke($token, $token->creator);

    // What loading an older SQL dump by hand does.
    DB::table('api_tokens')->where('id', $token->id)->update($row);

    $this->withToken($plain)->getJson('/api/v1/status')->assertUnauthorized();
});

it('refuses every token when the seal file is absent', function () {
    [, $plain] = apiToken();

    File::delete(config('folio.api.seal_path'));

    $this->withToken($plain)->getJson('/api/v1/status')->assertUnauthorized();
});

it('stops a token when its owner is disabled or loses the owner role', function (array $change) {
    $owner = User::factory()->create();
    [, $plain] = apiToken(owner: $owner);
    $this->withToken($plain)->getJson('/api/v1/status')->assertOk();

    $owner->forceFill($change)->save();

    $this->withToken($plain)->getJson('/api/v1/status')->assertUnauthorized();
})->with([
    'disabled' => [['disabled_at' => '2026-01-01 00:00:00']],
    'new role' => [['role' => Role::ReadOnlyAdmin]],
]);

it('stores only the fingerprint of a token', function () {
    [$token, $plain] = apiToken();

    expect($plain)->toStartWith('folio_')->and(strlen($plain))->toBeGreaterThanOrEqual(46)
        ->and($token->token_hash)->toBe(hash('sha256', $plain))
        ->and(json_encode(DB::table('api_tokens')->get()))->not->toContain($plain)
        ->and(File::get(config('folio.api.seal_path')))->not->toContain($plain);
});

it('refuses an expiry longer than a year, or none', function (int $days) {
    expect(fn () => apiToken(days: $days))->toThrow(InvalidArgumentException::class);
})->with([0, 366]);

it('requires the permission of each route', function () {
    $company = Company::factory()->create(['api_sharing' => 'always']);
    $mission = Mission::factory()->for($company)->for(SalesDocument::factory()->for($company), 'quote')->create();
    $invoice = Invoice::factory()->for($company)->create();
    $contact = Contact::factory()->for($company)->create();
    $contract = Contract::factory()->for($company)->create();
    $routes = [
        ApiAbility::Companies->value => ['/api/v1/companies', "/api/v1/companies/{$company->public_id}"],
        ApiAbility::CompanyDetails->value => ["/api/v1/companies/{$company->public_id}/details"],
        ApiAbility::ContactDetails->value => ["/api/v1/contacts/{$contact->public_id}/details"],
        ApiAbility::Contracts->value => ["/api/v1/contracts/{$contract->public_id}"],
        ApiAbility::Payments->value => ['/api/v1/payments', '/api/v1/credit-notes'],
        ApiAbility::Documents->value => ["/api/v1/quotes/{$mission->quote->public_id}/pdf", "/api/v1/invoices/{$invoice->public_id}/pdf"],
        ApiAbility::Contacts->value => ['/api/v1/contacts', "/api/v1/companies/{$company->public_id}/contacts"],
        ApiAbility::Engagements->value => ['/api/v1/contracts', '/api/v1/missions', "/api/v1/missions/{$mission->public_id}"],
        ApiAbility::MissionDetails->value => ["/api/v1/missions/{$mission->public_id}/details"],
        ApiAbility::Tasks->value => ["/api/v1/missions/{$mission->public_id}/tasks"],
        ApiAbility::Quotes->value => ['/api/v1/quotes', "/api/v1/quotes/{$mission->quote->public_id}"],
        ApiAbility::Invoices->value => ['/api/v1/invoices', "/api/v1/invoices/{$invoice->public_id}"],
    ];

    foreach (ApiAbility::cases() as $ability) {
        [, $plain] = apiToken([$ability]);

        foreach ($routes as $needed => $urls) {
            foreach ($urls as $url) {
                $response = $this->withToken($plain)->getJson($url);
                $needed === $ability->value ? $response->assertOk() : $response->assertForbidden()->assertJsonPath('error.code', 'missing_permission');
            }
        }

        $this->withToken($plain)->getJson('/api/v1/status')->assertOk()->assertJsonPath('data.permissions', [$ability->value]);
    }
});

it('refuses an address outside the allowed list', function () {
    [, $plain] = apiToken(ips: ['203.0.113.7', '2001:db8::/32', '198.51.100.0/24']);
    $call = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->withToken($plain)->getJson('/api/v1/status');

    $call('203.0.113.7')->assertOk();
    $call('198.51.100.200')->assertOk();
    $call('2001:db8::5')->assertOk();
    $call('203.0.113.8')->assertForbidden()->assertJsonPath('error.code', 'ip_not_allowed');
});

it('reads the client address from a trusted proxy only', function () {
    [, $plain] = apiToken(ips: ['203.0.113.7']);
    $call = fn (string $remote) => $this->withServerVariables(['REMOTE_ADDR' => $remote])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7'])->withToken($plain)->getJson('/api/v1/status');

    // 192.0.2.0/24 is the trusted proxy range of the test suite.
    $call('192.0.2.10')->assertOk()->assertJsonPath('data.client_ip', '203.0.113.7');
    $call('198.51.100.1')->assertForbidden();
});

it('limits the requests of a token', function () {
    config(['folio.api.rate_per_minute' => 3]);
    [, $plain] = apiToken();

    foreach (range(1, 3) as $i) {
        $this->withToken($plain)->getJson('/api/v1/status')->assertOk();
    }

    $this->withToken($plain)->getJson('/api/v1/status')->assertTooManyRequests()
        ->assertJsonPath('error.code', 'too_many_requests')->assertHeader('Retry-After');
});

it('limits failed attempts from one address only', function () {
    config(['folio.api.failures_per_minute' => 3]);

    foreach (range(1, 3) as $i) {
        $this->withToken('folio_wrong')->getJson('/api/v1/status')->assertUnauthorized();
    }

    $this->withToken('folio_wrong')->getJson('/api/v1/status')->assertTooManyRequests();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withToken('folio_wrong')->getJson('/api/v1/status')->assertUnauthorized();
});

it('never lets a panel session open the API', function () {
    $this->actingAs(User::factory()->withAppAuthentication()->create());

    foreach (API_ROUTES as $url) {
        $this->getJson($url)->assertUnauthorized();
    }
});

it('never lets a token open the panel or its downloads', function () {
    [, $plain] = apiToken();

    foreach (['/app', '/app/companies', '/exports/x', '/backups/x'] as $url) {
        $this->withToken($plain)->get($url)->assertRedirect(route('filament.app.auth.login'));
    }

    $this->assertGuest();
});

it('sends no-store, no cookie and no CORS header', function () {
    [, $plain] = apiToken();

    foreach ([$this->withToken($plain)->getJson('/api/v1/status', ['Origin' => 'https://other.test']), $this->getJson('/api/v1/status', ['Origin' => 'https://other.test'])] as $response) {
        expect($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->headers->getCookies())->toBe([])
            ->and($response->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
    }

    $preflight = $this->call('OPTIONS', '/api/v1/companies', server: ['HTTP_ORIGIN' => 'https://other.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET']);
    expect($preflight->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
});

it('logs creation, revocation and daily use, without the token or an address', function () {
    [$token, $plain] = apiToken();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->withToken($plain)->getJson('/api/v1/status')->assertOk();
    $this->withToken($plain)->getJson('/api/v1/status')->assertOk();

    expect($token->fresh()->last_used_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'api used')->count())->toBe(1);

    $this->travel(1)->days();
    $this->withToken($plain)->getJson('/api/v1/status')->assertOk();
    app(ApiTokens::class)->revoke($token->fresh(), $token->creator);

    $events = Activity::query()->where('event', 'like', 'api %')->orderBy('id')->get();
    expect($events->pluck('event')->all())->toBe(['api token created', 'api used', 'api used', 'api token revoked'])
        ->and($events->toJson())->not->toContain($plain)
        ->not->toContain($token->token_hash)
        ->not->toContain('203.0.113.7')
        ->not->toContain($token->creator->email)
        ->and(ApiToken::query()->count())->toBe(1);
});

it('revokes the tokens for good when their owner is disabled or demoted', function (array $change, array $back) {
    $owner = User::factory()->create();
    [$token, $plain] = apiToken(owner: $owner);

    $owner->forceFill($change)->save();
    $owner->forceFill($back)->save();

    expect($token->fresh()->revoked_at)->not->toBeNull();
    $this->withToken($plain)->getJson('/api/v1/status')->assertUnauthorized();
})->with([
    'disabled then enabled' => [['disabled_at' => '2026-01-01 00:00:00'], ['disabled_at' => null]],
    'demoted then promoted' => [['role' => Role::Accountant], ['role' => Role::Owner]],
]);

it('checks the owner again, on the database, when a token is created', function () {
    $owner = User::factory()->create();
    // The object a request loaded before another owner disabled the account.
    $stale = User::query()->findOrFail($owner->id);
    $owner->forceFill(['disabled_at' => now()])->save();

    expect(fn () => apiToken(owner: $stale))->toThrow(InvalidArgumentException::class)
        ->and(ApiToken::query()->count())->toBe(0);
});

it('still disables an owner when the seal file cannot be written', function () {
    $owner = User::factory()->create();
    [$token, $plain] = apiToken(owner: $owner);
    // A directory where the lock file should be: nothing can be written.
    File::delete(config('folio.api.seal_path').'.lock');
    File::makeDirectory(config('folio.api.seal_path').'.lock');

    $owner->forceFill(['disabled_at' => now()])->save();

    expect($owner->fresh()->isActive())->toBeFalse()
        ->and($token->fresh()->revoked_at)->not->toBeNull();
    $this->withToken($plain)->getJson('/api/v1/status')->assertUnauthorized();
    File::deleteDirectory(config('folio.api.seal_path').'.lock');
});

it('does not let refused attempts block a valid token of the same address', function () {
    config(['folio.api.failures_per_minute' => 3]);
    [, $plain] = apiToken();

    foreach (range(1, 3) as $i) {
        $this->withToken('folio_wrong')->getJson('/api/v1/status')->assertUnauthorized();
    }

    $this->withToken('folio_wrong')->getJson('/api/v1/status')->assertTooManyRequests();
    $this->withToken($plain)->getJson('/api/v1/status')->assertOk();
});

it('answers 404 to an unknown method when the API is off', function () {
    apiEnable(false);

    foreach (['/api/v1/status', '/api/v1/companies'] as $url) {
        $response = $this->call('FOO', $url)->assertNotFound()->assertJsonPath('error.code', 'not_found');
        expect($response->headers->has('Allow'))->toBeFalse();
    }
});
