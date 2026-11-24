<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Context;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Branded error pages with a plain message and a reference, never a stack trace, SQL,
 * file path or setting (SECURITY.md item 12).
 */
final class ErrorPage
{
    private const STATUSES = [403, 404, 419, 429, 500, 503];

    public static function render(Response $response, Request $request): Response
    {
        $status = $response->getStatusCode();

        if (! in_array($status, self::STATUSES, true)) {
            return $response;
        }

        // Callers that asked for JSON, such as the loan estimator, keep a JSON answer.
        if ($request->expectsJson() && ! $request->hasHeader('X-Inertia')) {
            return $response;
        }

        // Local debugging keeps Laravel's detailed page. APP_DEBUG is off in production.
        if ($status >= 500 && App::hasDebugModeEnabled()) {
            return $response;
        }

        $reference = Context::get('reference');
        $retryAfter = $response->headers->get('Retry-After');

        $page = Inertia::render('error', [
            'status' => $status,
            'reference' => is_string($reference) ? $reference : null,
            'retryAfterMinutes' => $status === 429 && is_numeric($retryAfter) ? max(1, (int) ceil(((int) $retryAfter) / 60)) : null,
        ])->toResponse($request)->setStatusCode($status);

        if (is_string($retryAfter)) {
            $page->headers->set('Retry-After', $retryAfter);
        }

        return $page;
    }
}
