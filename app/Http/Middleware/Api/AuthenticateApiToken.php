<?php

namespace App\Http\Middleware\Api;

use App\Enums\ApiAbility;
use App\Support\Api\ApiResponse;
use App\Support\Api\ApiTokens;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer token of the Authorization header, nothing else: no session, no cookie, no query
 * parameter. Optional parameters: the permission the route needs, or several when any of them will do.
 */
class AuthenticateApiToken
{
    public const ATTRIBUTE = 'apiToken';

    public function __construct(private readonly ApiTokens $tokens) {}

    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $plain = $request->bearerToken();
        $token = $plain === null ? null : $this->tokens->find($plain);

        if ($token === null) {
            return $this->refused($request, ApiResponse::error(401, 'unauthenticated', 'A valid API token is required.', ['WWW-Authenticate' => 'Bearer']));
        }

        if (! $this->tokens->allows($token, $request->ip())) {
            return $this->refused($request, ApiResponse::error(403, 'ip_not_allowed', 'This token may not be used from this address.'));
        }

        // Counted before it is compared: parallel requests cannot all slip under the limit.
        $key = 'api-token:'.$token->id;

        if (RateLimiter::hit($key) > (int) config('folio.api.rate_per_minute')) {
            return ApiResponse::tooManyRequests(RateLimiter::availableIn($key));
        }

        $this->tokens->touch($token);

        $held = array_filter(array_map(ApiAbility::from(...), $abilities), $token->can(...));

        if ($abilities !== [] && $held === []) {
            return ApiResponse::error(403, 'missing_permission', 'This token lacks the '.implode(' or ', $abilities).' permission.');
        }

        // Writes have a lower limit of their own, on top of the general one.
        if (array_filter($held, fn (ApiAbility $ability): bool => $ability->writes()) !== [] && RateLimiter::hit('api-write:'.$token->id) > (int) config('folio.api.writes_per_minute')) {
            return ApiResponse::tooManyRequests(RateLimiter::availableIn('api-write:'.$token->id));
        }

        $request->attributes->set(self::ATTRIBUTE, $token);

        return $next($request);
    }

    /**
     * Refused attempts of one address are limited. A valid token is never held back by them:
     * other callers may share its address.
     */
    private function refused(Request $request, JsonResponse $response): JsonResponse
    {
        $key = 'api-failures:'.$request->ip();

        return RateLimiter::hit($key) > (int) config('folio.api.failures_per_minute')
            ? ApiResponse::tooManyRequests(RateLimiter::availableIn($key))
            : $response;
    }
}
