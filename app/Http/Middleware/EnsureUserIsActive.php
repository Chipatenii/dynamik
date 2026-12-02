<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Models\User;
use App\Support\Text;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * SECURITY.md item 5: a disabled account is logged out on its next request.
 */
final class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next, string $guard): Response
    {
        $user = Auth::guard($guard)->user();

        if (! $user instanceof User || $user->is_active) {
            return $next($request);
        }

        Auth::guard($guard)->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($guard === 'borrower') {
            return redirect()->route('borrower.login')->with('status', Text::get('borrower.account_disabled'));
        }

        $portal = Portal::from($guard);

        return redirect($portal->route('login'))->with('status', Text::get($portal->lang('account_disabled')));
    }
}
