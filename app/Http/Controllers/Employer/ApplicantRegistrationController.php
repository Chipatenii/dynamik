<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Employers\Actions\RegisterEmployerApplicant;
use App\Domain\Employers\Data\PendingApplicant;
use App\Domain\Employers\Mail\ApplicantPasswordLink;
use App\Domain\Identity\Actions\RequestOtp;
use App\Domain\Identity\Actions\SendPasswordLink;
use App\Domain\Identity\Actions\VerifyOtp;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Exceptions\RegistrationConflict;
use App\Domain\Identity\Otp\OtpChallenge;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\ZambianMobile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\VerifyCodeRequest;
use App\Http\Requests\Employer\RegisterApplicantRequest;
use App\Http\Support\FlowState;
use App\Http\Support\OtpMessages;
use App\Http\Support\PortalFlows\EmployerRegistrationFlow;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Employer self-registration, first step (DYN-CR-002, PHASES.md P1-D1). The HR or payroll
 * contact enters the code sent by SMS or the one sent by email (Innocent, 30 Dec 2026); only
 * then is the account and the draft application created, and the password link emailed, which
 * also confirms the email.
 */
final class ApplicantRegistrationController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('employer/register');
    }

    public function store(RegisterApplicantRequest $request, RequestOtp $requestOtp): RedirectResponse
    {
        $applicant = $request->applicant();

        try {
            $this->sendCodes($request, $requestOtp, $applicant);
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['phone' => OtpMessages::throttled($exception)]);
        }

        return redirect()->route('employer.register.verify');
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return $this->restart();
        }

        return Inertia::render('employer/register-verify', [
            'phone' => ZambianMobile::format($flow->applicant->phone),
            'emailSent' => $flow->emailSent,
            'smsSent' => $flow->smsSent,
            // The first code sent, which is the emailed one when there is one.
            'localCode' => OtpMessages::localEmailCode($flow->challengeIds[0]),
        ]);
    }

    public function verify(VerifyCodeRequest $request, VerifyOtp $verifyOtp, RegisterEmployerApplicant $register): RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return $this->restart();
        }

        try {
            $challenge = $verifyOtp->either($flow->challengeIds, OtpPurpose::EmployerRegistration, $request->code());
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        }

        FlowState::forget($request->session(), EmployerRegistrationFlow::KEY);

        try {
            $user = $register->handle($flow->applicant, phoneConfirmed: $challenge->phone !== null);
        } catch (RegistrationConflict) {
            return redirect()->route('employer.register')->withErrors(['email' => Text::get('employer.registration_conflict')]);
        }

        // Sent after the account is saved. If the mail server fails, the applicant can ask
        // for a new link with "Forgot password", so the sign-up still goes through.
        try {
            Mail::to((string) $user->email)->send(new ApplicantPasswordLink($user->name, SendPasswordLink::url($user, Portal::Employer)));
        } catch (TransportExceptionInterface $exception) {
            report($exception);
        }

        return redirect()->route('employer.register.sent');
    }

    public function resend(Request $request, RequestOtp $requestOtp): RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return $this->restart();
        }

        try {
            $this->sendCodes($request, $requestOtp, $flow->applicant);
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['code' => OtpMessages::throttled($exception)]);
        }

        return back()->with('status', Text::get('borrower.code_sent'));
    }

    public function sent(): Response
    {
        return Inertia::render('employer/register-sent');
    }

    /**
     * By SMS and email once borrower email codes are on, and by SMS only before that.
     *
     * @throws OtpThrottled
     */
    private function sendCodes(Request $request, RequestOtp $requestOtp, PendingApplicant $applicant): void
    {
        $visitor = (string) $request->ip();
        $challenges = EmailCodes::enabled()
            ? $requestOtp->employerSignUp($applicant->phone, $applicant->email, $visitor)
            : [$requestOtp->handle(OtpPurpose::EmployerRegistration, $applicant->phone, null, $visitor)];

        FlowState::put($request->session(), EmployerRegistrationFlow::KEY, new EmployerRegistrationFlow(
            applicant: $applicant,
            challengeIds: array_map(static fn (OtpChallenge $challenge): string => $challenge->id, $challenges),
            smsSent: array_filter($challenges, static fn (OtpChallenge $challenge): bool => $challenge->phone !== null) !== [],
            emailSent: EmailCodes::enabled(),
        ));
    }

    private function flow(Request $request): ?EmployerRegistrationFlow
    {
        return FlowState::get($request->session(), EmployerRegistrationFlow::KEY, EmployerRegistrationFlow::class);
    }

    private function restart(): RedirectResponse
    {
        return redirect()->route('employer.register')->with('status', Text::get('employer.registration_expired'));
    }
}
