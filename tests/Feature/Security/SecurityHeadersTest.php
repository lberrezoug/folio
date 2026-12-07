<?php

it('sends the security headers', function (string $uri) {
    $response = $this->get($uri);

    $response->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
        ->assertHeader('Permissions-Policy')
        ->assertHeader('Content-Security-Policy');

    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9]{32}' 'unsafe-eval';/")
        ->not->toContain("script-src 'self' 'unsafe-inline'");
})->with([
    'connexion' => '/app/login',
    'redirection' => '/',
    'page inconnue' => '/une-page-qui-n-existe-pas',
]);

it('lets the upload and PDF preview workers run, from the site and blob: URLs only', function () {
    $policy = (string) $this->get('/app/login')->headers->get('Content-Security-Policy');

    expect($policy)->toContain("worker-src 'self' blob:;")
        ->not->toMatch('/worker-src[^;]*(\\*|https?:|data:)/');
});

it('allows passkeys on the site itself and blocks camera and microphone', function () {
    // A reverse proxy may deny publickey-credentials-* by default; Folio's own policy wins.
    $policy = (string) $this->get('/app/login')->headers->get('Permissions-Policy');

    expect($policy)
        ->toContain('publickey-credentials-create=(self)')
        ->toContain('publickey-credentials-get=(self)')
        ->toContain('camera=()')
        ->toContain('microphone=()');
});

it('sets the CSP nonce on the page scripts', function () {
    $response = $this->get('/app/login');

    preg_match("/'nonce-([A-Za-z0-9]+)'/", (string) $response->headers->get('Content-Security-Policy'), $matches);

    expect($matches[1] ?? null)->not->toBeNull();
    $response->assertSee('nonce="'.$matches[1].'"', escape: false);
});

it('sends HSTS over HTTPS only', function () {
    $this->get('/app/login')->assertHeaderMissing('Strict-Transport-Security');

    $this->get('https://localhost/app/login')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('closes robots.txt', function () {
    expect(file_get_contents(public_path('robots.txt')))
        ->toContain('User-agent: *')
        ->toContain('Disallow: /');
});
