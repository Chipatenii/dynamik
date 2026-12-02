<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Domain\Identity\Actions\ConfirmTwoFactor;
use App\Domain\Identity\Actions\UseTwoFactorCode;
use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\LoginLockout;
use App\Domain\Identity\Support\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\TwoFactorCodeRequest;
use App\Http\Support\FlowState;
use App\Http\Support\PortalFlows\PortalLoginFlow;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The 2FA step of staff and employer login, and first-time setup of an authenticator app
 * (SECURITY.md item 2). Wrong codes count towards the same 5-failure lockout as wrong
 * passwords.
 */
final class TwoFactorController extends Controller
{
    public function challenge(Request $request): Response|RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return $this->restart($request);
        }

        if ($user->two_factor_confirmed_at === null) {
            return redirect(Portal::fromRequest($request)->route('two-factor.setup'));
        }

        return Inertia::render('portal/two-factor-challenge', ['portal' => Portal::fromRequest($request)->value]);
    }

    public function verify(TwoFactorCodeRequest $request, UseTwoFactorCode $useCode): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null || $user->two_factor_confirmed_at === null) {
            return $this->restart($request);
        }

        if (! $useCode->handle($user, $request->code(), $request->usesRecoveryCode())) {
            return $this->wrongCode($request, $user);
        }

        LoginLockout::for(Portal::fromRequest($request)->value, (string) $user->email)->clear();
        FlowState::forget($request->session(), PortalLoginFlow::key(Portal::fromRequest($request)));

        return $this->logIn($request, $user);
    }

    public function setup(Request $request, TwoFactor $twoFactor): Response|RedirectResponse
    {
        $flow = $this->flow($request);
        $user = $flow === null ? null : Portal::fromRequest($request)->find($flow->userId);

        if ($flow === null || $user === null || ! $user->is_active) {
            return $this->restart($request);
        }

        if ($user->two_factor_confirmed_at !== null) {
            return redirect(Portal::fromRequest($request)->route('two-factor.challenge'));
        }

        // The secret stays in the encrypted session until a code proves the app works.
        $secret = $flow->newSecret ?? $twoFactor->newSecret();
        FlowState::put($request->session(), PortalLoginFlow::key(Portal::fromRequest($request)), new PortalLoginFlow($flow->userId, $flow->startedAt, $secret));

        return Inertia::render('portal/two-factor-setup', [
            'portal' => Portal::fromRequest($request)->value,
            'qrCode' => $twoFactor->qrCodeDataUri((string) $user->email, $secret),
            'secret' => $secret,
        ]);
    }

    public function confirm(TwoFactorCodeRequest $request, TwoFactor $twoFactor, ConfirmTwoFactor $confirm): RedirectResponse
    {
        $flow = $this->flow($request);
        $user = $flow === null ? null : Portal::fromRequest($request)->find($flow->userId);

        if ($flow === null || $user === null || ! $user->is_active || $user->two_factor_confirmed_at !== null) {
            return $this->restart($request);
        }

        if ($flow->newSecret === null) {
            return redirect(Portal::fromRequest($request)->route('two-factor.setup'));
        }

        $timestep = $twoFactor->verify($flow->newSecret, $request->code(), null);

        if ($timestep === null) {
            return $this->wrongCode($request, $user);
        }

        $codes = $confirm->handle($user, $flow->newSecret, $timestep);

        LoginLockout::for(Portal::fromRequest($request)->value, (string) $user->email)->clear();
        FlowState::forget($request->session(), PortalLoginFlow::key(Portal::fromRequest($request)));
        $this->logIn($request, $user);

        // Shown once on the next page, never stored in readable form.
        $request->session()->flash('recoveryCodes', $codes);

        return redirect(Portal::fromRequest($request)->route('two-factor.recovery-codes'));
    }

    public function recoveryCodes(Request $request): Response|RedirectResponse
    {
        $codes = $request->session()->get('recoveryCodes');

        if (! is_array($codes)) {
            return redirect(Portal::fromRequest($request)->route('home'));
        }

        return Inertia::render('portal/recovery-codes', ['portal' => Portal::fromRequest($request)->value, 'codes' => array_values(array_filter($codes, 'is_string'))]);
    }

    private function wrongCode(Request $request, User $user): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $until = LoginLockout::for($portal->value, (string) $user->email)->recordFailure();

        if ($until === null) {
            return back()->withErrors(['code' => Text::get($portal->lang('code_wrong'))]);
        }

        FlowState::forget($request->session(), PortalLoginFlow::key($portal));
        $minutes = LoginLockout::minutesLeft($until);

        return redirect($portal->route('login'))->withErrors(['email' => Text::choice($portal->lang('login_locked'), $minutes, ['minutes' => $minutes])]);
    }

    private function logIn(Request $request, User $user): RedirectResponse
    {
        Auth::guard(Portal::fromRequest($request)->guard())->login($user);
        $request->session()->regenerate();

        return redirect()->intended(Portal::fromRequest($request)->route('home'));
    }

    private function flow(Request $request): ?PortalLoginFlow
    {
        $flow = FlowState::get($request->session(), PortalLoginFlow::key(Portal::fromRequest($request)), PortalLoginFlow::class);

        return $flow === null || $flow->expired() ? null : $flow;
    }

    private function pendingUser(Request $request): ?User
    {
        $flow = $this->flow($request);
        $user = $flow === null ? null : Portal::fromRequest($request)->find($flow->userId);

        return $user !== null && $user->is_active ? $user : null;
    }

    private function restart(Request $request): RedirectResponse
    {
        $portal = Portal::fromRequest($request);

        return redirect($portal->route('login'))->with('status', Text::get($portal->lang('flow_expired')));
    }
}
