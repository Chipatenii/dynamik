<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\AccountLockedSms;
use App\Domain\Identity\Support\BorrowerAccounts;
use App\Domain\Identity\Support\EmailCodes;
use App\Domain\Identity\Support\LoginLockout;
use App\Domain\Identity\Support\LoginName;
use App\Domain\Notifications\Jobs\SendSms;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Login is open to guests. authenticate() checks the password.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            // A mobile number or an email address. The field keeps the name it had for numbers only.
            'phone' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => EmailCodes::text('login_name_required'),
            'phone.string' => EmailCodes::text('login_name_format'),
            'phone.max' => EmailCodes::text('login_name_format'),
            'password.required' => Text::get('borrower.password_required'),
            'password.string' => Text::get('borrower.password_required'),
            'password.max' => EmailCodes::text('login_failed'),
        ];
    }

    /**
     * Checks the login name and password against borrower accounts only. After 5
     * failures the account is locked for 15 minutes and the holder is told by SMS
     * (SECURITY.md item 2). Login names without an account lock the same way, so the
     * answer never shows whether an account exists. The route's login limiter adds
     * 5 requests a minute per login name and visitor (SECURITY.md item 7).
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $loginName = LoginName::normalise($this->string('phone')->toString());
        $user = LoginName::find($loginName);
        // One lock for each account, so typing its email address gives no extra tries. What
        // was typed is used when there is no account, so every input locks the same way.
        $lockout = LoginLockout::for('borrower', $user->phone ?? $loginName);
        $lockedUntil = $lockout->lockedUntil();

        if ($lockedUntil !== null) {
            throw $this->locked($lockedUntil);
        }

        $provider = BorrowerAccounts::provider();
        $password = $this->string('password')->toString();
        $valid = $user instanceof User && $provider->validateCredentials($user, ['password' => $password]);

        if (! $user instanceof User) {
            // Takes as long as a real check, so timing does not show who has an account.
            Hash::make($password);
        }

        // A disabled account fails like a wrong password (SECURITY.md item 5).
        if (! $valid || ! $user->is_active) {
            $until = $lockout->recordFailure();

            if ($until === null) {
                throw ValidationException::withMessages(['phone' => EmailCodes::text('login_failed')]);
            }

            if ($user instanceof User) {
                SendSms::dispatch(new AccountLockedSms($user->id))->onQueue(Config::string('sms.otp_queue'));
            }

            throw $this->locked($until);
        }

        $lockout->clear();

        // SECURITY.md item 11: moves the stored hash to the current algorithm settings.
        $provider->rehashPasswordIfRequired($user, ['password' => $password]);

        return $user;
    }

    private function locked(int $until): ValidationException
    {
        $minutes = LoginLockout::minutesLeft($until);

        return ValidationException::withMessages(['phone' => Text::choice('borrower.login_locked', $minutes, ['minutes' => $minutes])]);
    }
}
