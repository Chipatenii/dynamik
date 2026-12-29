<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Identity\Actions\RequestOtp;
use App\Domain\Identity\Actions\ResetBorrowerPassword;
use App\Domain\Identity\Actions\VerifyOtp;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Exceptions\InvalidOtp;
use App\Domain\Identity\Exceptions\OtpThrottled;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\BorrowerAccounts;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\LoginName;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Notifications\Support\SmsHealth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\ForgotPasswordRequest;
use App\Http\Requests\Borrower\ResetPasswordRequest;
use App\Http\Support\BorrowerFlows\PasswordResetFlow;
use App\Http\Support\FlowState;
use App\Http\Support\OtpMessages;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Password reset by code (SYSTEM_DESIGN.md section 8). A number or address with no account
 * gets the same pages and messages, so the form cannot reveal who is registered.
 */
final class PasswordResetController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('borrower/forgot-password', ['emailLogin' => EmailCodes::enabled()]);
    }

    public function store(ForgotPasswordRequest $request, RequestOtp $requestOtp): RedirectResponse
    {
        $loginName = $request->loginName();
        $user = LoginName::find($loginName);
        $userId = $user?->id;
        // The limits on codes follow the account, so its number and address share them.
        $phone = $user->phone ?? $loginName;

        try {
            $challenge = $requestOtp->handle(OtpPurpose::PasswordReset, $phone, $userId, (string) $request->ip(), deliver: $userId !== null);
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['phone' => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), PasswordResetFlow::KEY, new PasswordResetFlow($loginName, $phone, $userId, $challenge->id));

        return redirect()->route('borrower.password.reset');
    }

    public function edit(Request $request): Response|RedirectResponse
    {
        $flow = FlowState::get($request->session(), PasswordResetFlow::KEY, PasswordResetFlow::class);

        if ($flow === null) {
            return $this->restart();
        }

        return Inertia::render('borrower/reset-password', [
            'loginName' => LoginName::isEmail($flow->loginName) ? $flow->loginName : ZambianMobile::format($flow->loginName),
            'emailLogin' => EmailCodes::enabled(),
            // The same for every visitor, so it says nothing about the account.
            'smsPaused' => EmailCodes::enabled() && SmsHealth::paused(),
            'localCode' => OtpMessages::localCode($flow->phone),
            'passwordMinLength' => Config::integer('identity.password_min_length'),
        ]);
    }

    public function update(ResetPasswordRequest $request, VerifyOtp $verifyOtp, ResetBorrowerPassword $resetPassword): RedirectResponse
    {
        $flow = FlowState::get($request->session(), PasswordResetFlow::KEY, PasswordResetFlow::class);

        if ($flow === null) {
            return $this->restart();
        }

        try {
            $challenge = $verifyOtp->handle($flow->challengeId, OtpPurpose::PasswordReset, $request->code());
        } catch (InvalidOtp $exception) {
            return back()->withErrors(['code' => OtpMessages::invalid($exception)]);
        }

        $user = $challenge->userId === null ? null : BorrowerAccounts::find($challenge->userId);

        if (! $user instanceof User) {
            // Only reachable with a number that has no account, where no code was ever sent.
            return back()->withErrors(['code' => EmailCodes::text('code_wrong')]);
        }

        $resetPassword->handle($user, $request->password());
        FlowState::forget($request->session(), PasswordResetFlow::KEY);

        return redirect()->route('borrower.login')->with('status', Text::get('borrower.password_changed'));
    }

    public function resend(Request $request, RequestOtp $requestOtp): RedirectResponse
    {
        $flow = FlowState::get($request->session(), PasswordResetFlow::KEY, PasswordResetFlow::class);

        if ($flow === null) {
            return $this->restart();
        }

        try {
            $challenge = $requestOtp->handle(OtpPurpose::PasswordReset, $flow->phone, $flow->userId, (string) $request->ip(), deliver: $flow->userId !== null);
        } catch (OtpThrottled $exception) {
            return back()->withErrors(['code' => OtpMessages::throttled($exception)]);
        }

        FlowState::put($request->session(), PasswordResetFlow::KEY, new PasswordResetFlow($flow->loginName, $flow->phone, $flow->userId, $challenge->id));

        return back()->with('status', Text::get('borrower.code_sent'));
    }

    private function restart(): RedirectResponse
    {
        return redirect()->route('borrower.password.request')->with('status', Text::get('borrower.flow_expired'));
    }
}
