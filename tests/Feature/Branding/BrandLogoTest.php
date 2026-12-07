<?php

use App\Settings\IdentitySettings;
use App\Support\Branding\PanelBranding;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function brandingStoreLogo(string $property, string $name = 'logo.png'): string
{
    $path = UploadedFile::fake()->image($name, 200, 60)->store('branding', 'local');
    $identity = app(IdentitySettings::class);
    $identity->{$property} = $path;
    $identity->save();

    return $path;
}

beforeEach(function () {
    Storage::fake('local');
});

it('returns 404 without a registered logo', function () {
    $this->get('/brand/logo')->assertNotFound();
    $this->get('/brand/logo-dark')->assertNotFound();
});

it('serves the logo without authentication, with its type and a long cache if the URL is versioned', function () {
    brandingStoreLogo('logo_path');
    $url = app(PanelBranding::class)->logoUrl();

    expect($url)->toContain('/brand/logo?v=');

    $response = $this->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Cache-Control'))
        ->toContain('max-age=31536000')
        ->toContain('immutable');
});

it('does not cache an unversioned URL for long', function () {
    brandingStoreLogo('logo_path');

    $cache = $this->get('/brand/logo')->assertOk()->headers->get('Cache-Control');

    expect($cache)->toContain('no-cache')->not->toContain('immutable');
});

it('changes URL when the logo changes', function () {
    brandingStoreLogo('logo_path');
    $first = app(PanelBranding::class)->logoUrl();

    brandingStoreLogo('logo_path', 'autre.png');
    $second = app(PanelBranding::class)->logoUrl();

    expect($second)->not->toBe($first);
});

it('answers 304 when the ETag matches', function () {
    brandingStoreLogo('logo_path');
    $etag = $this->get('/brand/logo')->headers->get('ETag');

    expect($etag)->not->toBeNull();

    $this->get('/brand/logo', ['If-None-Match' => $etag])->assertStatus(304);
});

it('serves the dark variant separately and does not advertise it without a file', function () {
    brandingStoreLogo('logo_path');

    expect(app(PanelBranding::class)->logoUrl(dark: true))->toBeNull();
    $this->get('/brand/logo-dark')->assertNotFound();

    brandingStoreLogo('logo_dark_path', 'sombre.png');

    expect(app(PanelBranding::class)->logoUrl(dark: true))->toContain('/brand/logo-dark?v=');
    $this->get('/brand/logo-dark')->assertOk();
});

it('refuses to serve a file that is neither an image nor an SVG', function (string $name, string $content) {
    Storage::disk('local')->put("branding/{$name}", $content);
    $identity = app(IdentitySettings::class);
    $identity->logo_path = "branding/{$name}";
    $identity->save();

    expect(app(PanelBranding::class)->logoUrl())->toBeNull();
    $this->get('/brand/logo')->assertNotFound();
})->with([
    'PDF' => ['logo.pdf', '%PDF-1.4 faux logo'],
    'HTML renamed to SVG' => ['logo.svg', '<html><body><script>alert(1)</script></body></html>'],
    'malformed SVG' => ['casse.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect></svg'],
]);

it('serves a sanitised SVG logo, under a closed security policy', function () {
    Storage::disk('local')->put('branding/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><rect width="10" height="10" onclick="alert(2)"/></svg>');
    $identity = app(IdentitySettings::class);
    $identity->logo_path = 'branding/logo.svg';
    $identity->save();

    $response = $this->get(app(PanelBranding::class)->logoUrl());

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'")->toContain('sandbox')
        ->and($response->getContent())->toContain('<rect')
        ->not->toContain('script')
        ->not->toContain('onclick');
});

it('never leaves the branding folder, even if the setting points elsewhere', function () {
    UploadedFile::fake()->image('confidentiel.png')->storeAs('secrets', 'confidentiel.png', 'local');
    $identity = app(IdentitySettings::class);
    $identity->logo_path = 'secrets/confidentiel.png';
    $identity->save();

    expect(app(PanelBranding::class)->logoUrl())->toBeNull();
    $this->get('/brand/logo')->assertNotFound();

    $identity->logo_path = 'branding/../secrets/confidentiel.png';
    $identity->save();

    expect(app(PanelBranding::class)->logoUrl())->toBeNull();
    $this->get('/brand/logo')->assertNotFound();
});

it('ignores any path parameter in the request', function () {
    brandingStoreLogo('logo_path');

    $this->get('/brand/logo?path=../../.env&file=/etc/passwd')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
});

it('shows the logo on the login page and keeps the text without a logo', function () {
    $this->get('/app/login')->assertOk()->assertDontSee('/brand/logo', false)->assertSee('Folio');

    brandingStoreLogo('logo_path');

    $this->get('/app/login')->assertOk()->assertSee('/brand/logo?v=', false);
});

it('uses the logo as favicon when it exists', function () {
    expect(app(PanelBranding::class)->faviconUrl())->toBeNull();

    brandingStoreLogo('logo_path');

    expect(app(PanelBranding::class)->faviconUrl())->toBe(app(PanelBranding::class)->logoUrl());
});

it('serves an uploaded favicon instead of the logo, without authentication', function () {
    brandingStoreLogo('logo_path');
    $path = brandingStoreLogo('favicon_path', 'favicon.png');
    $url = app(PanelBranding::class)->faviconUrl();

    expect($url)->toContain('/brand/favicon?v=')
        ->and($url)->not->toBe(app(PanelBranding::class)->logoUrl());

    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get('/app/login')->assertOk()->assertSee('/brand/favicon?v=', false);

    expect(app(PanelBranding::class)->faviconPath())->toBe($path);
});

it('falls back to the logo when the favicon file is missing or invalid', function () {
    brandingStoreLogo('logo_path');
    $identity = app(IdentitySettings::class);
    $identity->favicon_path = '../.env';
    $identity->save();

    expect(app(PanelBranding::class)->faviconUrl())->toBe(app(PanelBranding::class)->logoUrl());
    $this->get('/brand/favicon')->assertNotFound();
});

it('serves an SVG favicon sanitised, under a closed security policy', function () {
    Storage::disk('local')->put('branding/icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><circle r="4"/></svg>');
    $identity = app(IdentitySettings::class);
    $identity->favicon_path = 'branding/icon.svg';
    $identity->save();

    $response = $this->get('/brand/favicon')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');

    expect($response->getContent())->not->toContain('<script')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'");
});
