<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Identity\Actions\RequestOtp;
use App\Domain\Identity\Actions\VerifyOtp;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\BorrowerAccounts;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Notifications\Support\SmsHealth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\LoginRequest;
use App\Http\Requests\Borrower\VerifyCodeRequest;
use App\Http\Support\BorrowerFlows\LoginFlow;
use App\Http\Support\FlowState;
use App\Http\Support\OtpMessages;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Borrower login with a mobile number or confirmed email address and a password, plus a code on a new device
 * (SYSTEM_DESIGN.md section 8).
 */
final class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('borrower/login', ['emailLogin' => EmailCodes::enabled()]);
    }

    public function store(LoginRequest $request, TrustedDevices $devices, RequestOtp $requestOtp): RedirectResponse
    {
        $user = $request->authenticate();
        $phone = (string) $user->phone;

        if ($devices->trusts($request, $user)) {
            return $this->logIn($request, $user);
        }

        try {
            $challenge = $requestOtp->handle(OtpPurpose::NewDevice, $phone, $user->id, (string) $request->ip());
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['phone' => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), LoginFlow::KEY, new LoginFlow($user->id, $phone, $challenge->id));

        return redirect()->route('borrower.login.verify');
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        $flow = FlowState::get($request->session(), LoginFlow::KEY, LoginFlow::class);

        if ($flow === null) {
            return $this->restart();
        }

        $user = BorrowerAccounts::find($flow->userId);
        $email = $user?->emailForCodes();
        $byPhone = $user?->phoneForSms() !== null;

        return Inertia::render('borrower/verify-device', [
            'phone' => $byPhone ? ZambianMobile::format($flow->phone) : null,
            // Said without showing the address, as the number typed may be all they know.
            'emailed' => $email !== null,
            // With an unconfirmed number, the address is what they typed to log in.
            'onlyEmail' => $byPhone ? null : $email,
            'smsPaused' => $byPhone && $email !== null && SmsHealth::paused(),
            'localCode' => OtpMessages::localCode($flow->phone),
        ]);
    }

    public function verify(VerifyCodeRequest $request, VerifyOtp $verifyOtp, TrustedDevices $devices): RedirectResponse
    {
        $flow = FlowState::get($request->session(), LoginFlow::KEY, LoginFlow::class);

        if ($flow === null) {
            return $this->restart();
        }

        try {
            $verifyOtp->handle($flow->challengeId, OtpPurpose::NewDevice, $request->code());
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        }

        FlowState::forget($request->session(), LoginFlow::KEY);

        // Looked up through the borrower provider, so only a borrower account can log in here.
        $user = BorrowerAccounts::find($flow->userId);

        if (! $user instanceof User) {
            return $this->restart();
        }

        Cookie::queue($devices->cookieFor($user));

        return $this->logIn($request, $user);
    }

    public function resend(Request $request, RequestOtp $requestOtp): RedirectResponse
    {
        $flow = FlowState::get($request->session(), LoginFlow::KEY, LoginFlow::class);

        if ($flow === null) {
            return $this->restart();
        }

        try {
            $challenge = $requestOtp->handle(OtpPurpose::NewDevice, $flow->phone, $flow->userId, (string) $request->ip());
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['code' => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), LoginFlow::KEY, new LoginFlow($flow->userId, $flow->phone, $challenge->id));

        return back()->with('status', Text::get('borrower.code_sent'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('borrower')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function logIn(Request $request, User $user): RedirectResponse
    {
        Auth::guard('borrower')->login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('borrower.dashboard'));
    }

    private function restart(): RedirectResponse
    {
        return redirect()->route('borrower.login')->with('status', Text::get('borrower.flow_expired'));
    }
}
