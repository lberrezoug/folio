<?php

namespace App\Http\Middleware\Api;

use App\Settings\ApiSettings;
use App\Support\Api\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Outermost API middleware: responses are never stored, and a disabled API answers 404 as if
 * there were none.
 */
class EnsureApiEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = app(ApiSettings::class)->enabled ? $next($request) : ApiResponse::notFound();
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
