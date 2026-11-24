<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * A short reference for each request. Error pages show it and every log line carries
 * it, so a borrower's report can be matched to the log without showing any detail
 * (SECURITY.md item 12).
 */
final class AssignReference
{
    public function handle(Request $request, Closure $next): Response
    {
        Context::add('reference', strtoupper(bin2hex(random_bytes(4))));

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
