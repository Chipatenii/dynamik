<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * SECURITY.md item 2 and PHASES.md P1-R3: each portal signs its user out once they have
 * made no request to it for its idle limit (config/identity.php). Only the portal being
 * visited is checked and touched, so a borrower page never keeps a staff login alive, and
 * signing out of one portal leaves the others as they are. The page warns before the limit
 * and then reloads, so this check is what actually signs the person out.
 */
final class SignOutWhenIdle
{
    // URL prefix => [guard, login route].
    private const PORTALS = [
        'admin' => ['staff', 'admin.login'],
        'employer' => ['employer', 'employer.login'],
        'app' => ['borrower', 'borrower.login'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        [$guard, $login] = self::portal($request) ?? [null, null];

        if ($guard === null || $login === null || ! $request->hasSession()) {
            return $next($request);
        }

        $user = Auth::guard($guard)->user();

        if ($user === null) {
            return $next($request);
        }

        $session = $request->session();
        $key = self::key($guard);
        $now = now()->getTimestamp();
        $last = $session->get($key);

        // The stored time belongs to this login only, so an earlier login's time never counts.
        if (is_array($last) && ($last['user'] ?? null) === $user->getAuthIdentifier()
            && $now - (int) ($last['at'] ?? $now) >= self::limitSeconds($guard)) {
            Auth::guard($guard)->logout();
            $session->forget($key);
            $session->migrate(true);
            $session->regenerateToken();

            return redirect()->route($login);
        }

        $session->put($key, ['user' => $user->getAuthIdentifier(), 'at' => $now]);

        return $next($request);
    }

    /**
     * The guard and login route of the portal a request is for, or null for the public site.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function portal(Request $request): ?array
    {
        foreach (self::PORTALS as $prefix => $portal) {
            if ($request->is($prefix, "{$prefix}/*")) {
                return $portal;
            }
        }

        return null;
    }

    // Every login starts a fresh idle clock for its portal (AppServiceProvider).
    public static function loggedIn(Login $event): void
    {
        $request = request();

        if (in_array($event->guard, array_column(self::PORTALS, 0), true) && $request->hasSession()) {
            $request->session()->put(self::key($event->guard), [
                'user' => $event->user->getAuthIdentifier(),
                'at' => now()->getTimestamp(),
            ]);
        }
    }

    public static function limitSeconds(string $guard): int
    {
        return (int) config("identity.idle_minutes.{$guard}") * 60;
    }

    private static function key(string $guard): string
    {
        return "idle.{$guard}";
    }
}
