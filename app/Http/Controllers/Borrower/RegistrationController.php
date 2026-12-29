<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Actions\RegisterBorrower;
use App\Domain\Identity\Actions\RequestOtp;
use App\Domain\Identity\Actions\VerifyOtp;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Exceptions\RegistrationConflict;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\NrcHasher;
use App\Domain\Identity\Support\TrustedDevices;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Notifications\Support\SmsHealth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\RegisterRequest;
use App\Http\Requests\Borrower\VerifyCodeRequest;
use App\Http\Support\BorrowerFlows\PhoneFlow;
use App\Http\Support\BorrowerFlows\RegistrationFlow;
use App\Http\Support\FlowState;
use App\Http\Support\OtpMessages;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Borrower sign-up (PHASES.md P1-05 and P1-R5). The email address and the mobile number are
 * each sent a code of their own at the same time. The email's code creates the account, so a
 * sign-up never waits for an SMS. PhoneController then takes the number's code.
 */
final class RegistrationController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('borrower/register', [
            'passwordMinLength' => Config::integer('identity.password_min_length'),
            'asksForEmail' => EmailCodes::enabled(),
            // Active MOU partners, chosen at sign-up (Innocent, 2 December 2026).
            'employers' => Employer::query()
                ->where('status', EmployerStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Employer $employer): array => ['id' => $employer->id, 'name' => $employer->name])
                ->all(),
        ]);
    }

    public function store(RegisterRequest $request, NrcHasher $hasher, RequestOtp $requestOtp): RedirectResponse
    {
        $registration = $request->pendingRegistration($hasher);
        $visitor = (string) $request->ip();
        FlowState::forget($request->session(), PhoneFlow::KEY);

        try {
            $challenge = $registration->email === null
                ? $requestOtp->handle(OtpPurpose::Registration, $registration->phone, null, $visitor)
                : $requestOtp->confirmEmail($registration->email, $registration->phone, null, $visitor);
        } catch (OtpThrottled $exception) {
            return back()->withErrors([$registration->email === null ? 'phone' : 'email' => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), RegistrationFlow::KEY, new RegistrationFlow($registration, $challenge->id));

        if ($registration->email === null) {
            return redirect()->route('borrower.register.verify');
        }

        $this->sendPhoneCode($request, $requestOtp, $registration->phone);

        return redirect()->route('borrower.register.email');
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return $this->restart();
        }

        if ($flow->registration->email !== null) {
            return redirect()->route('borrower.register.email');
        }

        return Inertia::render('borrower/verify-phone', [
            'phone' => ZambianMobile::format($flow->registration->phone),
            'localCode' => OtpMessages::localCode($flow->registration->phone),
            'laterUrl' => null,
        ]);
    }

    public function verify(VerifyCodeRequest $request, VerifyOtp $verifyOtp, RegisterBorrower $registerBorrower, TrustedDevices $devices): RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return $this->restart();
        }

        if ($flow->registration->email !== null) {
            return redirect()->route('borrower.register.email');
        }

        try {
            $verifyOtp->handle($flow->challengeId, OtpPurpose::Registration, $request->code());
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        }

        return $this->finish($request, $flow, $registerBorrower, $devices);
    }

    public function emailVerification(Request $request): Response|RedirectResponse
    {
        $flow = $this->emailStep($request);

        if ($flow === null) {
            return $this->restart();
        }

        return Inertia::render('borrower/verify-email', [
            'email' => $flow->registration->email,
            'localCode' => OtpMessages::localEmailCode($flow->challengeId),
            'signingUp' => true,
            'smsPaused' => SmsHealth::paused(),
            'phoneCodeSent' => $request->session()->has(PhoneFlow::KEY),
        ]);
    }

    public function verifyEmail(VerifyCodeRequest $request, VerifyOtp $verifyOtp, RegisterBorrower $registerBorrower, TrustedDevices $devices): RedirectResponse
    {
        $flow = $this->emailStep($request);

        if ($flow === null) {
            return $this->restart();
        }

        try {
            $verifyOtp->handle($flow->challengeId, OtpPurpose::EmailConfirmation, $request->code());
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        }

        return $this->finish($request, $flow, $registerBorrower, $devices);
    }

    private function finish(Request $request, RegistrationFlow $flow, RegisterBorrower $registerBorrower, TrustedDevices $devices): RedirectResponse
    {
        FlowState::forget($request->session(), RegistrationFlow::KEY);

        try {
            $user = $registerBorrower->handle($flow->registration);
        } catch (RegistrationConflict) {
            return redirect()->route('borrower.register')->withErrors(['phone' => EmailCodes::text('registration_conflict')]);
        }

        Auth::guard('borrower')->login($user);
        $request->session()->regenerate();

        // A code was just entered on this device, so it does not need one at the next login.
        Cookie::queue($devices->cookieFor($user));

        // The number comes next, unless SMS is not working (Innocent, 29 Dec 2026).
        if ($user->phone_verified_at === null) {
            return SmsHealth::paused()
                ? redirect()->route('borrower.documents.index')->with('status', Text::get('borrower.sms_unavailable_later'))
                : redirect()->route('borrower.phone.verify');
        }

        // The documents come straight after sign-up, and can be finished later (P1-06).
        return redirect()->route('borrower.documents.index');
    }

    /**
     * A new code for the email address, or for the number while email codes are switched off.
     */
    public function resend(Request $request, RequestOtp $requestOtp): RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return $this->restart();
        }

        $registration = $flow->registration;

        try {
            $challenge = $registration->email === null
                ? $requestOtp->handle(OtpPurpose::Registration, $registration->phone, null, (string) $request->ip())
                : $requestOtp->confirmEmail($registration->email, $registration->phone, null, (string) $request->ip());
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['code' => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), RegistrationFlow::KEY, new RegistrationFlow($registration, $challenge->id));

        return back()->with('status', Text::get('borrower.code_sent'));
    }

    /**
     * The number's own code, at the same moment as the email's. The sign-up never waits for it.
     */
    private function sendPhoneCode(Request $request, RequestOtp $requestOtp, string $phone): void
    {
        if (SmsHealth::paused()) {
            return;
        }

        try {
            $challenge = $requestOtp->confirmPhone($phone, null, (string) $request->ip());
        } catch (OtpThrottled) {
            // The borrower can ask for one after the email step.
            return;
        }

        FlowState::put($request->session(), PhoneFlow::KEY, new PhoneFlow($phone, $challenge->id));
    }

    private function flow(Request $request): ?RegistrationFlow
    {
        return FlowState::get($request->session(), RegistrationFlow::KEY, RegistrationFlow::class);
    }

    private function emailStep(Request $request): ?RegistrationFlow
    {
        $flow = $this->flow($request);

        return $flow?->registration->email === null ? null : $flow;
    }

    private function restart(): RedirectResponse
    {
        return redirect()->route('borrower.register')->with('status', Text::get('borrower.flow_expired'));
    }
}
