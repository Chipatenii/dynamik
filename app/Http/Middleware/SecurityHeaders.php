<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * SECURITY.md item 1. Every response gets the security headers. The CSP nonce is new
 * on each request, and Vite, Ziggy and Inertia put it on their own script and style
 * tags, so no inline script or style needs 'unsafe-inline'.
 */
final class SecurityHeaders
{
    /**
     * @var array<string, string>
     */
    private const HEADERS = [
        'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(), payment=()',
        'Cross-Origin-Opener-Policy' => 'same-origin',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = (string) Vite::useCspNonce();

        /** @var Response $response */
        $response = $next($request);

        // PHP adds X-Powered-By itself. expose_php = Off on the server stops it for good (P1-01).
        header_remove('X-Powered-By');
        $response->headers->remove('X-Powered-By');

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        // Laravel's detailed error page in local debugging uses inline styles, so it
        // goes without the policy. Production never shows that page (SECURITY.md item 12).
        if (! (App::hasDebugModeEnabled() && $response->getStatusCode() >= 500)) {
            $response->headers->set('Content-Security-Policy', $this->policy($nonce));
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $scripts = "'self' 'nonce-{$nonce}'";
        $styles = "'self' 'nonce-{$nonce}'";
        $fonts = "'self'";
        $connect = "'self'";

        // The Vite dev server, only while it runs during local development.
        if (App::environment('local') && Vite::isRunningHot()) {
            $server = trim((string) file_get_contents(Vite::hotFile()));
            $socket = (string) preg_replace('/^http/', 'ws', $server);
            $scripts .= " {$server}";
            $styles .= " {$server}";
            $fonts .= " {$server}";
            $connect .= " {$server} {$socket}";
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src {$scripts}",
            "style-src {$styles}",
            "img-src 'self' data:",
            "font-src {$fonts}",
            "connect-src {$connect}",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }
}
