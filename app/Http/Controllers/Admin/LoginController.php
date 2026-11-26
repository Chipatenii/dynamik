<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use App\Http\Support\FlowState;
use App\Http\Support\StaffFlows\StaffLoginFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff login with email and password, always followed by 2FA (SECURITY.md item 2).
 * The staff member is logged in only once the code step is done.
 */
final class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('admin/login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $request->authenticate();

        FlowState::put($request->session(), StaffLoginFlow::KEY, new StaffLoginFlow($user->id, now()->getTimestamp()));

        return redirect()->route($user->two_factor_confirmed_at === null ? 'admin.two-factor.setup' : 'admin.two-factor.challenge');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('staff')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
