<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Http\Middleware\AssignReference;
use App\Http\Middleware\EnsureBorrowerEmailConfirmed;
use App\Http\Middleware\EnsureTwoFactorConfirmed;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SignOutWhenIdle;
use App\Http\Support\ErrorPage;
use App\Support\Text;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        // Outside the web group, so the uptime monitor's checks start no sessions.
        then: function (): void {
            Route::get('/health', HealthController::class)->middleware('throttle:health')->name('health');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every response, including pages that do not exist (SECURITY.md items 1 and 12).
        $middleware->prepend([
            AssignReference::class,
            SecurityHeaders::class,
        ]);

        // 120 requests a minute per user or visitor (SECURITY.md item 7). Idle portal logins
        // are signed out first (SECURITY.md item 2), before any page or shared data is built.
        $middleware->web(append: [
            SignOutWhenIdle::class,
            HandleInertiaRequests::class,
            'throttle:web',
        ]);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'borrower.email' => EnsureBorrowerEmailConfirmed::class,
            'portal.2fa' => EnsureTwoFactorConfirmed::class,
        ]);

        // Each portal sends people to its own login and home page.
        $middleware->redirectGuestsTo(fn (Request $request): string => match (true) {
            $request->is('admin', 'admin/*') => route('admin.login'),
            $request->is('employer', 'employer/*') => route('employer.login'),
            default => route('borrower.login'),
        });
        $middleware->redirectUsersTo(fn (Request $request): string => match (true) {
            $request->is('admin', 'admin/*') => route('admin.home'),
            $request->is('employer', 'employer/*') => route('employer.home'),
            default => route('borrower.dashboard'),
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never put these back into the session after a failed form (CLAUDE.md section 6, rule 13).
        $exceptions->dontFlash(['nrc', 'code', 'password', 'password_confirmation', 'current_password', 'net_pay', 'other_loans']);

        // Document links last a few minutes. An old one sends the borrower back to their
        // documents, where every link is new.
        $exceptions->render(function (InvalidSignatureException $exception, Request $request): ?RedirectResponse {
            if (! $request->routeIs('borrower.documents.show')) {
                return null;
            }

            return redirect()->route('borrower.documents.index')->with('status', Text::get('kyc.link_expired'));
        });

        // Branded error pages with a plain message and a reference (SECURITY.md item 12).
        $exceptions->respond(fn (Response $response, Throwable $exception, Request $request): Response => ErrorPage::render($response, $request));
    })->create();
