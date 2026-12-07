<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers applied to all responses.
 *
 * Scripts are allowed by nonce: Livewire and Filament read it through
 * Vite::cspNonce(). Two relaxations are imposed by Filament 5, see
 * docs/security.md: 'unsafe-eval' (Alpine expressions, Alpine's CSP build
 * does not support them) and 'unsafe-inline' for styles (<style> tags and
 * style attributes without nonce).
 */
class SecurityHeaders
{
    public const SVG_POLICY = "default-src 'none'; style-src 'unsafe-inline'; sandbox";

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Str::random(32);
        Vite::useCspNonce($nonce);

        $response = $next($request);

        $headers = $response->headers;
        // An SVG opened directly is a full document: it gets a closed policy
        // (nothing executes, nothing loads), stricter than the pages' one.
        $svg = str_starts_with((string) $headers->get('Content-Type'), 'image/svg+xml');
        $headers->set('Content-Security-Policy', $svg ? self::SVG_POLICY : $this->contentSecurityPolicy($nonce));
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Sent explicitly so it overrides a reverse proxy default that denies passkeys (WebAuthn).
        $headers->set('Permissions-Policy', implode(', ', [
            'publickey-credentials-create=(self)',
            'publickey-credentials-get=(self)',
            'camera=()',
            'microphone=()',
            'geolocation=()',
            'payment=()',
            'usb=()',
            'interest-cohort=()',
        ]));
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $headers->remove('X-Powered-By');

        if ($request->isSecure() && config('security.hsts.enabled')) {
            $headers->set('Strict-Transport-Security', 'max-age='.config('security.hsts.max_age').'; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            // FilePond (Filament file uploads) runs its image processing in workers built from
            // blob: URLs; pdf.js loads its worker from the site itself. Without this directive the
            // browser falls back to script-src, which allows neither.
            "worker-src 'self' blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);
    }
}
