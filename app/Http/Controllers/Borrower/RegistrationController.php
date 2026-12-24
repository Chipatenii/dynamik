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
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\RegisterRequest;
use App\Http\Requests\Borrower\VerifyCodeRequest;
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
 * Borrower sign-up (PHASES.md P1-05 and P1-R5). The account is created only after the
 * mobile number is confirmed with an SMS code, then the email address with a code of its own.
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

        try {
            $challenge = $requestOtp->handle(OtpPurpose::Registration, $registration->phone, null, (string) $request->ip());
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['phone' => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), RegistrationFlow::KEY, new RegistrationFlow($registration, $challenge->id));

        return redirect()->route('borrower.register.verify');
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        $flow = FlowState::get($request->session(), RegistrationFlow::KEY, RegistrationFlow::class);

        if ($flow === null) {
            return $this->restart();
        }

        if ($flow->phoneConfirmed) {
            return redirect()->route('borrower.register.email');
        }

        return Inertia::render('borrower/verify-phone', [
            'phone' => ZambianMobile::format($flow->registration->phone),
            'localCode' => OtpMessages::localCode($flow->registration->phone),
        ]);
    }

    public function verify(VerifyCodeRequest $request, VerifyOtp $verifyOtp, RequestOtp $requestOtp, RegisterBorrower $registerBorrower, TrustedDevices $devices): RedirectResponse
    {
        $flow = FlowState::get($request->session(), RegistrationFlow::KEY, RegistrationFlow::class);

        if ($flow?->phoneConfirmed === true) {
            return redirect()->route('borrower.register.email');
        }

        if ($flow === null || $flow->challengeId === null) {
            return $this->restart();
        }

        try {
            $verifyOtp->handle($flow->challengeId, OtpPurpose::Registration, $request->code());
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        }

        if ($flow->registration->email === null) {
            return $this->finish($request, $flow, $registerBorrower, $devices);
        }

        // The used SMS code is gone, so the step is saved even when the email code must wait.
        $emailStep = new RegistrationFlow($flow->registration, null, phoneConfirmed: true);
        FlowState::put($request->session(), RegistrationFlow::KEY, $emailStep);
        $throttled = $this->sendCode($request, $requestOtp, $emailStep);
        $next = redirect()->route('borrower.register.email');

        return $throttled === null ? $next : $next->withErrors(['code' => OtpMessages::throttled($throttled)]);
    }

    public function emailVerification(Request $request): Response|RedirectResponse
    {
        $flow = $this->emailStep($request);

        if ($flow === null) {
            return $this->restart();
        }

        return Inertia::render('borrower/verify-email', [
            'email' => $flow->registration->email,
            'localCode' => $flow->challengeId === null ? null : OtpMessages::localEmailCode($flow->challengeId),
            'signingUp' => true,
        ]);
    }

    public function verifyEmail(VerifyCodeRequest $request, VerifyOtp $verifyOtp, RegisterBorrower $registerBorrower, TrustedDevices $devices): RedirectResponse
    {
        $flow = $this->emailStep($request);

        if ($flow === null) {
            return $this->restart();
        }

        try {
            if ($flow->challengeId === null) {
                throw InvalidOtp::expired();
            }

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

        // The number was just confirmed on this device, so it does not need a code at the next login.
        Cookie::queue($devices->cookieFor($user));

        // The documents come straight after sign-up, and can be finished later (P1-06).
        return redirect()->route('borrower.documents.index');
    }

    public function resend(Request $request, RequestOtp $requestOtp): RedirectResponse
    {
        $flow = FlowState::get($request->session(), RegistrationFlow::KEY, RegistrationFlow::class);

        if ($flow === null) {
            return $this->restart();
        }

        $throttled = $this->sendCode($request, $requestOtp, $flow);

        return $throttled === null
            ? back()->with('status', Text::get('borrower.code_sent'))
            : back()->withErrors(['code' => OtpMessages::throttled($throttled)]);
    }

    /**
     * Sends the code for the step the sign-up is at and remembers it, or returns why not.
     */
    private function sendCode(Request $request, RequestOtp $requestOtp, RegistrationFlow $flow): ?OtpThrottled
    {
        $registration = $flow->registration;

        try {
            $challenge = $flow->phoneConfirmed && $registration->email !== null
                ? $requestOtp->confirmEmail($registration->email, $registration->phone, null, (string) $request->ip())
                : $requestOtp->handle(OtpPurpose::Registration, $registration->phone, null, (string) $request->ip());
        } catch (OtpThrottled $exception) {
            return $exception;
        }

        FlowState::put($request->session(), RegistrationFlow::KEY, new RegistrationFlow($registration, $challenge->id, $flow->phoneConfirmed));

        return null;
    }

    private function emailStep(Request $request): ?RegistrationFlow
    {
        $flow = FlowState::get($request->session(), RegistrationFlow::KEY, RegistrationFlow::class);

        return $flow !== null && $flow->phoneConfirmed && $flow->registration->email !== null ? $flow : null;
    }

    private function restart(): RedirectResponse
    {
        return redirect()->route('borrower.register')->with('status', Text::get('borrower.flow_expired'));
    }
}
