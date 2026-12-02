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
 * Borrower sign-up (PHASES.md P1-05). The account is created only after the mobile
 * number is confirmed with an SMS code.
 */
final class RegistrationController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('borrower/register', [
            'passwordMinLength' => Config::integer('identity.password_min_length'),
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

        return Inertia::render('borrower/verify-phone', [
            'phone' => ZambianMobile::format($flow->registration->phone),
            'localCode' => OtpMessages::localCode($flow->registration->phone),
        ]);
    }

    public function verify(VerifyCodeRequest $request, VerifyOtp $verifyOtp, RegisterBorrower $registerBorrower, TrustedDevices $devices): RedirectResponse
    {
        $flow = FlowState::get($request->session(), RegistrationFlow::KEY, RegistrationFlow::class);

        if ($flow === null) {
            return $this->restart();
        }

        try {
            $verifyOtp->handle($flow->challengeId, OtpPurpose::Registration, $request->code());
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        }

        FlowState::forget($request->session(), RegistrationFlow::KEY);

        try {
            $user = $registerBorrower->handle($flow->registration);
        } catch (RegistrationConflict) {
            return redirect()->route('borrower.register')->withErrors(['phone' => Text::get('borrower.registration_conflict')]);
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

        try {
            $challenge = $requestOtp->handle(OtpPurpose::Registration, $flow->registration->phone, null, (string) $request->ip());
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['code' => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), RegistrationFlow::KEY, new RegistrationFlow($flow->registration, $challenge->id));

        return back()->with('status', Text::get('borrower.code_sent'));
    }

    private function restart(): RedirectResponse
    {
        return redirect()->route('borrower.register')->with('status', Text::get('borrower.flow_expired'));
    }
}
