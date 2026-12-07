<?php

namespace App\Http\Controllers;

use App\Support\Branding\PanelBranding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves only the settings logo (light or dark), without login:
 * the login page displays it. No request data designates a
 * file; the path comes from the settings and stays limited to `branding/`.
 */
class BrandLogoController extends Controller
{
    /**
     * @param  string  $asset  logo, logo-dark or favicon (route default, never from the request)
     */
    public function __invoke(Request $request, PanelBranding $branding, string $asset = 'logo'): Response
    {
        $path = match ($asset) {
            'favicon' => $branding->faviconPath(),
            'logo-dark' => $branding->validPath(dark: true),
            default => $branding->validPath(),
        };

        abort_if($path === null, 404);

        $disk = Storage::disk('local');
        $version = $branding->version($path);
        $etag = '"'.$version.'-'.$disk->lastModified($path).'"';

        // Versioned URL: the content never changes, one-year cache.
        $cache = $request->query('v') === $version
            ? 'public, max-age=31536000, immutable'
            : 'public, no-cache';

        // 304 response before any reading or sanitizing of the file.
        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, ['Cache-Control' => $cache, 'ETag' => $etag, 'X-Content-Type-Options' => 'nosniff']);
        }

        $content = $branding->content($path);
        abort_if($content === null, 404);

        // For an SVG, the SecurityHeaders middleware sets a closed policy (nothing executes in it).
        $headers = [
            'Content-Type' => $content['mime'],
            'Cache-Control' => $cache,
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ];

        return response($content['body'], 200, $headers);
    }
}
