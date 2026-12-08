<?php

use App\Http\Middleware\SecurityHeaders;
use App\Support\Api\ApiResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Container health check (dist/compose.yml): the app boots and answers.
        health: '/up',
        then: function (): void {
            Route::group([], base_path('routes/brand.php'));
            Route::middleware('web')->group(__DIR__.'/../routes/invitations.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trusted proxies come from config/trustedproxy.php (TRUSTED_PROXIES, read per request).
        // Only the headers a reverse proxy sends are honoured; no X-Forwarded-Prefix, no AWS ELB.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->append(SecurityHeaders::class);
        // Routes outside the panel (export download): a guest goes through the Filament login.
        $middleware->redirectGuestsTo(fn (): string => route('filament.app.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // An unknown method would answer 405 before the API says it is off: same 404 as the rest.
        $exceptions->render(fn (MethodNotAllowedHttpException $exception, Request $request) => $request->is('api', 'api/*')
            ? ApiResponse::notFound()->header('Cache-Control', 'no-store, private')
            : null);
    })->create();
