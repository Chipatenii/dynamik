<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Identity\Actions\ConfirmBorrowerEmail;
use App\Domain\Identity\Actions\RequestOtp;
use App\Domain\Identity\Actions\VerifyOtp;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Exceptions\RegistrationConflict;
use App\Domain\Identity\Support\EmailCodes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\EmailRequest;
use App\Http\Requests\Borrower\VerifyCodeRequest;
use App\Http\Support\BorrowerFlows\EmailFlow;
use App\Http\Support\CurrentBorrower;
use App\Http\Support\FlowState;
use App\Http\Support\OtpMessages;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Adding an email address to an account made before sign-up asked for one (PHASES.md P1-R5).
 * Changing a confirmed address is not offered.
 */
final class EmailController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        if (! $this->needsEmail($request)) {
            return redirect()->route('borrower.dashboard');
        }

        return Inertia::render('borrower/add-email');
    }

    public function store(EmailRequest $request, RequestOtp $requestOtp): RedirectResponse
    {
        if (! $this->needsEmail($request)) {
            return redirect()->route('borrower.dashboard');
        }

        return $this->send($request, $requestOtp, $request->email(), 'email')
            ?? redirect()->route('borrower.email.verify');
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return redirect()->route('borrower.email.edit');
        }

        return Inertia::render('borrower/verify-email', [
            'email' => $flow->email,
            'localCode' => OtpMessages::localEmailCode($flow->challengeId),
            'signingUp' => false,
        ]);
    }

    public function verify(VerifyCodeRequest $request, VerifyOtp $verifyOtp, ConfirmBorrowerEmail $confirm): RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return redirect()->route('borrower.email.edit');
        }

        try {
            $confirm->handle(CurrentBorrower::user($request), $verifyOtp->handle($flow->challengeId, OtpPurpose::EmailConfirmation, $request->code()));
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        } catch (RegistrationConflict) {
            FlowState::forget($request->session(), EmailFlow::KEY);

            return redirect()->route('borrower.email.edit')->withErrors(['email' => Text::get('borrower.email_taken')]);
        }

        FlowState::forget($request->session(), EmailFlow::KEY);

        return redirect()->route('borrower.dashboard')->with('status', Text::get('borrower.email_confirmed'));
    }

    public function resend(Request $request, RequestOtp $requestOtp): RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return redirect()->route('borrower.email.edit');
        }

        return $this->send($request, $requestOtp, $flow->email, 'code')
            ?? back()->with('status', Text::get('borrower.code_sent'));
    }

    /**
     * Sends a code and remembers it, or returns the page to go back to when it is too soon.
     */
    private function send(Request $request, RequestOtp $requestOtp, string $email, string $errorField): ?RedirectResponse
    {
        $user = CurrentBorrower::user($request);

        try {
            $challenge = $requestOtp->confirmEmail($email, (string) $user->phone, $user->id, (string) $request->ip());
        } catch (OtpThrottled $exception) {
            return back()->withErrors([$errorField => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), EmailFlow::KEY, new EmailFlow($email, $challenge->id));

        return null;
    }

    private function flow(Request $request): ?EmailFlow
    {
        return $this->needsEmail($request) ? FlowState::get($request->session(), EmailFlow::KEY, EmailFlow::class) : null;
    }

    private function needsEmail(Request $request): bool
    {
        return EmailCodes::enabled() && CurrentBorrower::user($request)->email_verified_at === null;
    }
}
