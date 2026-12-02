<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Domain\Identity\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\LoginRequest;
use App\Http\Support\FlowState;
use App\Http\Support\PortalFlows\PortalLoginFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff and employer login with email and password, always followed by 2FA
 * (SECURITY.md item 2). The user is logged in only once the code step is done.
 */
final class LoginController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('portal/login', ['portal' => Portal::fromRequest($request)->value]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $request->authenticate();

        FlowState::put($request->session(), PortalLoginFlow::key($portal), new PortalLoginFlow($user->id, now()->getTimestamp()));

        return redirect($portal->route($user->two_factor_confirmed_at === null ? 'two-factor.setup' : 'two-factor.challenge'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        Auth::guard($portal->guard())->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($portal->route('login'));
    }
}
