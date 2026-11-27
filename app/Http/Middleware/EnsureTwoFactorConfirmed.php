<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Models\User;
use App\Support\Text;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * SECURITY.md items 2 and 13: no staff page without 2FA. Login only finishes after the
 * code step, and this check also ends the session of anyone whose 2FA was reset.
 */
final class EnsureTwoFactorConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('staff')->user();

        if ($user instanceof User && $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null) {
            return $next($request);
        }

        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('status', Text::get('admin.two_factor_required'));
    }
}
