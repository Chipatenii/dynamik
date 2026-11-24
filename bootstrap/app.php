<?php

declare(strict_types=1);

use App\Http\Middleware\AssignReference;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Support\ErrorPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every response, including pages that do not exist (SECURITY.md items 1 and 12).
        $middleware->prepend([
            AssignReference::class,
            SecurityHeaders::class,
        ]);

        // 120 requests a minute per user or visitor (SECURITY.md item 7).
        $middleware->web(append: [
            HandleInertiaRequests::class,
            'throttle:web',
        ]);

        // Only the borrower portal exists so far. Staff and employer portals add their own
        // login pages in P1-08 and P1-X2.
        $middleware->redirectGuestsTo(fn () => route('borrower.login'));
        $middleware->redirectUsersTo(fn () => route('borrower.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never put these back into the session after a failed form (CLAUDE.md section 6, rule 13).
        $exceptions->dontFlash(['nrc', 'code', 'password', 'password_confirmation', 'current_password']);

        // Branded error pages with a plain message and a reference (SECURITY.md item 12).
        $exceptions->respond(fn (Response $response, Throwable $exception, Request $request): Response => ErrorPage::render($response, $request));
    })->create();
