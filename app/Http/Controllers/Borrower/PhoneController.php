<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Identity\Actions\ConfirmBorrowerPhone;
use App\Domain\Identity\Actions\RequestOtp;
use App\Domain\Identity\Actions\VerifyOtp;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Exceptions\RegistrationConflict;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Notifications\Support\SmsHealth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\PhoneRequest;
use App\Http\Requests\Borrower\VerifyCodeRequest;
use App\Http\Support\BorrowerFlows\PhoneFlow;
use App\Http\Support\CurrentBorrower;
use App\Http\Support\FlowState;
use App\Http\Support\OtpMessages;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Confirming the mobile number after sign-up, or correcting one that was mistyped (PHASES.md
 * P1-R5). It can wait, but not past the first application. Changing a confirmed number is
 * not offered.
 */
final class PhoneController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        if (! $this->needsPhone($request)) {
            return redirect()->route('borrower.dashboard');
        }

        return Inertia::render('borrower/confirm-phone', [
            'phone' => ZambianMobile::format((string) CurrentBorrower::user($request)->phone),
            'laterUrl' => $this->next($request),
        ]);
    }

    public function store(PhoneRequest $request, RequestOtp $requestOtp): RedirectResponse
    {
        if (! $this->needsPhone($request)) {
            return redirect()->route('borrower.dashboard');
        }

        return $this->send($request, $requestOtp, $request->phone(), 'phone')
            ?? redirect()->route('borrower.phone.verify');
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return redirect()->route('borrower.phone.edit');
        }

        return Inertia::render('borrower/verify-phone', [
            'phone' => ZambianMobile::format($flow->phone),
            'localCode' => OtpMessages::localCode($flow->phone),
            'laterUrl' => $this->next($request),
        ]);
    }

    public function verify(VerifyCodeRequest $request, VerifyOtp $verifyOtp, ConfirmBorrowerPhone $confirm): RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return redirect()->route('borrower.phone.edit');
        }

        try {
            $confirm->handle(CurrentBorrower::user($request), $verifyOtp->handle($flow->challengeId, OtpPurpose::PhoneConfirmation, $request->code()));
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        } catch (RegistrationConflict) {
            FlowState::forget($request->session(), PhoneFlow::KEY);

            return redirect()->route('borrower.phone.edit')->withErrors(['phone' => Text::get('borrower.phone_taken')]);
        }

        FlowState::forget($request->session(), PhoneFlow::KEY);

        return redirect()->to($this->next($request))->with('status', Text::get('borrower.phone_confirmed'));
    }

    public function resend(Request $request, RequestOtp $requestOtp): RedirectResponse
    {
        $flow = $this->flow($request);

        if ($flow === null) {
            return redirect()->route('borrower.phone.edit');
        }

        return $this->send($request, $requestOtp, $flow->phone, 'code')
            ?? back()->with('status', Text::get('borrower.code_sent'));
    }

    /**
     * Sends a code and remembers it, or returns the page to go back to when it cannot go out.
     */
    private function send(Request $request, RequestOtp $requestOtp, string $phone, string $errorField): ?RedirectResponse
    {
        if (SmsHealth::paused()) {
            return back()->withErrors([$errorField => Text::get('borrower.sms_unavailable_later')]);
        }

        try {
            $challenge = $requestOtp->confirmPhone($phone, CurrentBorrower::user($request)->id, (string) $request->ip());
        } catch (OtpThrottled $exception) {
            return back()->withErrors([$errorField => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), PhoneFlow::KEY, new PhoneFlow($phone, $challenge->id));

        return null;
    }

    private function flow(Request $request): ?PhoneFlow
    {
        return $this->needsPhone($request) ? FlowState::get($request->session(), PhoneFlow::KEY, PhoneFlow::class) : null;
    }

    private function needsPhone(Request $request): bool
    {
        return CurrentBorrower::user($request)->phone_verified_at === null;
    }

    // The documents come next after sign-up (P1-06).
    private function next(Request $request): string
    {
        return route(CurrentBorrower::profile($request)->kyc_status === KycStatus::NotSubmitted ? 'borrower.documents.index' : 'borrower.dashboard');
    }
}
