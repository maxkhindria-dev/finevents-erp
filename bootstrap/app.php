<?php

use App\Http\Middleware\EnforceSessionRules;
use App\Http\Middleware\EnsureMfaVerified;
use App\Http\Middleware\EnsureRecentMfa;
use App\Http\Middleware\SecurityHeaders;
use App\Security\SecurityMonitor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Security headers on every response, including errors and the /up health check.
        $middleware->append(SecurityHeaders::class);

        // Sign-in rules on every web request (12-hour limit, inactive accounts).
        $middleware->appendToGroup('web', EnforceSessionRules::class);

        $middleware->alias([
            'mfa' => EnsureMfaVerified::class,
            'mfa.fresh' => EnsureRecentMfa::class,
        ]);

        // Signed-out visitors are sent to the sign-in page.
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every "not allowed" (403) for a signed-in person is logged, and repeated
        // ones alert the Owner. The normal 403 page is still shown.
        $exceptions->render(function (Throwable $e, Request $request) {
            $denied = $e instanceof AuthorizationException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403);

            if ($denied) {
                app(SecurityMonitor::class)->accessDenied($request);
            }

            return null;
        });
    })->create();
