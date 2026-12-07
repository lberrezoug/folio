<?php

namespace App\Http\Middleware\Api;

use App\Enums\ApiAbility;
use App\Support\Api\ApiResponse;
use App\Support\Api\ApiTokens;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token of the Authorization header, nothing else: no session, no cookie, no query
 * parameter. Optional parameter: the permission the route needs.
 */
class AuthenticateApiToken
{
    public const ATTRIBUTE = 'apiToken';

    public function __construct(private readonly ApiTokens $tokens) {}

    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $failures = 'api-failures:'.$request->ip();

        if (RateLimiter::tooManyAttempts($failures, (int) config('folio.api.failures_per_minute'))) {
            return ApiResponse::tooManyRequests(RateLimiter::availableIn($failures));
        }

        $plain = $request->bearerToken();
        $token = $plain === null ? null : $this->tokens->find($plain);

        if ($token === null) {
            RateLimiter::hit($failures);

            return ApiResponse::error(401, 'unauthenticated', 'A valid API token is required.', ['WWW-Authenticate' => 'Bearer']);
        }

        if (! $this->tokens->allows($token, $request->ip())) {
            RateLimiter::hit($failures);

            return ApiResponse::error(403, 'ip_not_allowed', 'This token may not be used from this address.');
        }

        $key = 'api-token:'.$token->id;

        if (RateLimiter::tooManyAttempts($key, (int) config('folio.api.rate_per_minute'))) {
            return ApiResponse::tooManyRequests(RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key);
        $this->tokens->touch($token);

        if ($ability !== null && ! $token->can(ApiAbility::from($ability))) {
            return ApiResponse::error(403, 'missing_permission', "This token lacks the {$ability} permission.");
        }

        $request->attributes->set(self::ATTRIBUTE, $token);

        return $next($request);
    }
}
