<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Production: a reverse proxy (192.0.2.0/24 here, see phpunit.xml TRUSTED_PROXIES) ends TLS
// and forwards plain HTTP with X-Forwarded-* headers.

beforeEach(function () {
    Route::get('/_proxy-probe', fn (Request $request) => response()->json([
        'secure' => $request->isSecure(),
        'ip' => $request->ip(),
        'url' => url('/app'),
    ]));
});

function proxiesForwardedHeaders(): array
{
    return [
        'X-Forwarded-For' => '41.111.22.33',
        'X-Real-IP' => '41.111.22.33',
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'folio.example.dz',
    ];
}

it('sees a request relayed by the reverse proxy as HTTPS, with the real client IP', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])
        ->withHeaders(proxiesForwardedHeaders())
        ->get('http://folio-nginx/_proxy-probe')
        ->assertExactJson([
            'secure' => true,
            'ip' => '41.111.22.33',
            'url' => 'https://folio.example.dz/app',
        ]);
});

it('ignores X-Forwarded-* headers coming from an address outside the proxy network', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->withHeaders(proxiesForwardedHeaders())
        ->get('http://folio-nginx/_proxy-probe')
        ->assertExactJson([
            'secure' => false,
            'ip' => '198.51.100.7',
            'url' => 'http://folio-nginx/app',
        ]);
});

it('trusts only the proxy network', function () {
    expect(config('trustedproxy.proxies'))->toBe(['192.0.2.0/24']);
});

it('generates links on APP_URL in production, whatever the Host header', function () {
    // Host header poisoning (signed links, invitations): the debug port accepts any Host.
    config(['app.url' => 'https://folio.example.dz']);
    $this->app['env'] = 'production';
    (new AppServiceProvider($this->app))->boot();

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])
        ->withHeaders(['X-Forwarded-Host' => 'evil.example', 'X-Forwarded-Proto' => 'https'])
        ->get('http://evil.example/_proxy-probe')
        ->assertJsonPath('url', 'https://folio.example.dz/app');
});
