<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Identity\Actions\RequestOtp;
use App\Domain\Identity\Actions\VerifyOtp;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Offers\Actions\AcceptOffer;
use App\Domain\Offers\Actions\RejectOffer;
use App\Domain\Offers\Exceptions\OfferExpired;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\VerifyCodeRequest;
use App\Http\Support\CurrentBorrower;
use App\Http\Support\OtpMessages;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Accepting an offer with a code, or turning it down (SYSTEM_DESIGN.md section 6.4).
 */
final class OfferController extends Controller
{
    public static function sessionKey(Advance $advance): string
    {
        return 'offer_challenge.'.$advance->id;
    }

    public function sendCode(Request $request, Advance $advance, RequestOtp $requestOtp): RedirectResponse
    {
        Gate::authorize('view', $advance);
        $user = CurrentBorrower::user($request);

        if ($advance->status !== AdvanceStatus::Offered || $user->phone === null) {
            return back()->withErrors(['offer' => Text::get('borrower.advance_move_refused')]);
        }

        try {
            $challenge = $requestOtp->handle(OtpPurpose::OfferAcceptance, $user->phone, $user->id, (string) $request->ip());
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['code' => OtpMessages::throttled($exception)]);
        }

        $request->session()->put(self::sessionKey($advance), $challenge->id);

        return back()->with('status', match (true) {
            // An unconfirmed number never gets an SMS, outage or not.
            $user->phoneForSms() === null => Text::get('borrower.code_sent'),
            $challenge->phone === null => Text::get('borrower.code_emailed_only'),
            default => EmailCodes::text('offer_code_sent'),
        });
    }

    public function accept(VerifyCodeRequest $request, Advance $advance, VerifyOtp $verifyOtp, AcceptOffer $accept): RedirectResponse
    {
        Gate::authorize('view', $advance);
        $challengeId = $request->session()->get(self::sessionKey($advance));

        if (! is_string($challengeId)) {
            return back()->withErrors(['code' => Text::get('borrower.code_expired')]);
        }

        try {
            $challenge = $verifyOtp->handle($challengeId, OtpPurpose::OfferAcceptance, $request->code());
            $request->session()->forget(self::sessionKey($advance));
            $accept->handle($advance, CurrentBorrower::user($request), $challenge, (string) $request->ip(), $request->userAgent());
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        } catch (OfferExpired) {
            return back()->withErrors(['offer' => Text::get('borrower.offer_expired')]);
        } catch (AdvanceTransitionRefused) {
            return back()->withErrors(['offer' => Text::get('borrower.advance_move_refused')]);
        }

        return redirect()->route('borrower.advances.show', $advance)->with('status', Text::get('borrower.offer_accepted'));
    }

    public function reject(Request $request, Advance $advance, RejectOffer $reject): RedirectResponse
    {
        Gate::authorize('view', $advance);

        try {
            $reject->handle($advance, CurrentBorrower::user($request));
        } catch (AdvanceTransitionRefused) {
            return back()->withErrors(['offer' => Text::get('borrower.advance_move_refused')]);
        }

        $request->session()->forget(self::sessionKey($advance));

        return redirect()->route('borrower.advances.show', $advance)->with('status', Text::get('borrower.offer_rejected'));
    }
}
