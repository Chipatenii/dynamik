<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\AccountLockedSms;
use App\Domain\Identity\Support\BorrowerAccounts;
use App\Domain\Identity\Support\LoginLockout;
use App\Domain\Identity\Support\ZambianMobile;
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
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => Text::get('borrower.phone_required'),
            'phone.string' => Text::get('borrower.phone_format'),
            'phone.max' => Text::get('borrower.phone_format'),
            'password.required' => Text::get('borrower.password_required'),
            'password.string' => Text::get('borrower.password_required'),
            'password.max' => Text::get('borrower.login_failed'),
        ];
    }

    /**
     * Checks the mobile number and password against borrower accounts only. After 5
     * failures the number is locked for 15 minutes and the holder is told by SMS
     * (SECURITY.md item 2). Numbers without an account lock the same way, so the
     * answer never shows whether an account exists. The route's login limiter adds
     * 5 requests a minute per number and visitor (SECURITY.md item 7).
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $input = $this->string('phone')->toString();
        $phone = ZambianMobile::normalise($input);
        // The number as typed when it is not a valid mobile number, so every input locks the same way.
        $lockout = LoginLockout::for('borrower', $phone ?? $input);
        $lockedUntil = $lockout->lockedUntil();

        if ($lockedUntil !== null) {
            throw $this->locked($lockedUntil);
        }

        $provider = BorrowerAccounts::provider();
        $password = $this->string('password')->toString();
        $user = $phone === null ? null : $provider->retrieveByCredentials(['phone' => $phone]);
        $valid = $user instanceof User && $provider->validateCredentials($user, ['password' => $password]);

        if (! $user instanceof User) {
            // Takes as long as a real check, so timing does not show which numbers have accounts.
            Hash::make($password);
        }

        // A disabled account fails like a wrong password (SECURITY.md item 5).
        if (! $valid || ! $user->is_active) {
            $until = $lockout->recordFailure();

            if ($until === null) {
                throw ValidationException::withMessages(['phone' => Text::get('borrower.login_failed')]);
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
