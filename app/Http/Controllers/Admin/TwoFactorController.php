<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Actions\ConfirmTwoFactor;
use App\Domain\Identity\Actions\UseTwoFactorCode;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\LoginLockout;
use App\Domain\Identity\Support\StaffAccounts;
use App\Domain\Identity\Support\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TwoFactorCodeRequest;
use App\Http\Support\FlowState;
use App\Http\Support\StaffFlows\StaffLoginFlow;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The 2FA step of staff login, and first-time setup of an authenticator app
 * (SECURITY.md item 2). Wrong codes count towards the same 5-failure lockout as wrong
 * passwords.
 */
final class TwoFactorController extends Controller
{
    public function challenge(Request $request): Response|RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return $this->restart();
        }

        if ($user->two_factor_confirmed_at === null) {
            return redirect()->route('admin.two-factor.setup');
        }

        return Inertia::render('admin/two-factor-challenge');
    }

    public function verify(TwoFactorCodeRequest $request, UseTwoFactorCode $useCode): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null || $user->two_factor_confirmed_at === null) {
            return $this->restart();
        }

        if (! $useCode->handle($user, $request->code(), $request->usesRecoveryCode())) {
            return $this->wrongCode($request, $user);
        }

        LoginLockout::for('staff', (string) $user->email)->clear();
        FlowState::forget($request->session(), StaffLoginFlow::KEY);

        return $this->logIn($request, $user);
    }

    public function setup(Request $request, TwoFactor $twoFactor): Response|RedirectResponse
    {
        $flow = $this->flow($request);
        $user = $flow === null ? null : StaffAccounts::find($flow->userId);

        if ($flow === null || $user === null || ! $user->is_active) {
            return $this->restart();
        }

        if ($user->two_factor_confirmed_at !== null) {
            return redirect()->route('admin.two-factor.challenge');
        }

        // The secret stays in the encrypted session until a code proves the app works.
        $secret = $flow->newSecret ?? $twoFactor->newSecret();
        FlowState::put($request->session(), StaffLoginFlow::KEY, new StaffLoginFlow($flow->userId, $flow->startedAt, $secret));

        return Inertia::render('admin/two-factor-setup', [
            'qrCode' => $twoFactor->qrCodeDataUri((string) $user->email, $secret),
            'secret' => $secret,
        ]);
    }

    public function confirm(TwoFactorCodeRequest $request, TwoFactor $twoFactor, ConfirmTwoFactor $confirm): RedirectResponse
    {
        $flow = $this->flow($request);
        $user = $flow === null ? null : StaffAccounts::find($flow->userId);

        if ($flow === null || $user === null || ! $user->is_active || $user->two_factor_confirmed_at !== null) {
            return $this->restart();
        }

        if ($flow->newSecret === null) {
            return redirect()->route('admin.two-factor.setup');
        }

        $timestep = $twoFactor->verify($flow->newSecret, $request->code(), null);

        if ($timestep === null) {
            return $this->wrongCode($request, $user);
        }

        $codes = $confirm->handle($user, $flow->newSecret, $timestep);

        LoginLockout::for('staff', (string) $user->email)->clear();
        FlowState::forget($request->session(), StaffLoginFlow::KEY);
        $this->logIn($request, $user);

        // Shown once on the next page, never stored in readable form.
        $request->session()->flash('recoveryCodes', $codes);

        return redirect()->route('admin.two-factor.recovery-codes');
    }

    public function recoveryCodes(Request $request): Response|RedirectResponse
    {
        $codes = $request->session()->get('recoveryCodes');

        if (! is_array($codes)) {
            return redirect()->route('admin.home');
        }

        return Inertia::render('admin/recovery-codes', ['codes' => array_values(array_filter($codes, 'is_string'))]);
    }

    private function wrongCode(Request $request, User $user): RedirectResponse
    {
        $until = LoginLockout::for('staff', (string) $user->email)->recordFailure();

        if ($until === null) {
            return back()->withErrors(['code' => Text::get('admin.code_wrong')]);
        }

        FlowState::forget($request->session(), StaffLoginFlow::KEY);
        $minutes = LoginLockout::minutesLeft($until);

        return redirect()->route('admin.login')->withErrors(['email' => Text::choice('admin.login_locked', $minutes, ['minutes' => $minutes])]);
    }

    private function logIn(Request $request, User $user): RedirectResponse
    {
        Auth::guard('staff')->login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('admin.home'));
    }

    private function flow(Request $request): ?StaffLoginFlow
    {
        $flow = FlowState::get($request->session(), StaffLoginFlow::KEY, StaffLoginFlow::class);

        return $flow === null || $flow->expired() ? null : $flow;
    }

    private function pendingUser(Request $request): ?User
    {
        $flow = $this->flow($request);
        $user = $flow === null ? null : StaffAccounts::find($flow->userId);

        return $user !== null && $user->is_active ? $user : null;
    }

    private function restart(): RedirectResponse
    {
        return redirect()->route('admin.login')->with('status', Text::get('admin.flow_expired'));
    }
}
