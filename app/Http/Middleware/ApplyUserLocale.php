<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Locales;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Interface language of the request: the signed-in user's language, otherwise the default
 * language (sign-in page, invitation link).
 */
class ApplyUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = Locales::resolve($user instanceof User ? $user->locale : null);

        app()->setLocale($locale);
        Carbon::setLocale($locale);
        CarbonImmutable::setLocale($locale);

        return $next($request);
    }
}
