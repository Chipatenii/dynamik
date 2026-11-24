<?php

declare(strict_types=1);

namespace App\Http\Requests\Borrower;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\AccountLockedSms;
use App\Domain\Identity\Support\BorrowerAccounts;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Notifications\Jobs\SendSms;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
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
        $account = $this->accountKey();
        $lockKey = 'login-lock:'.$account;
        $failuresKey = 'login-failures:'.$account;
        $lockedUntil = Cache::get($lockKey);

        if (is_int($lockedUntil) && $lockedUntil > now()->getTimestamp()) {
            throw $this->locked($lockedUntil);
        }

        $provider = BorrowerAccounts::provider();
        $phone = ZambianMobile::normalise($this->string('phone')->toString());
        $password = $this->string('password')->toString();
        $user = $phone === null ? null : $provider->retrieveByCredentials(['phone' => $phone]);

        if (! $user instanceof User || ! $provider->validateCredentials($user, ['password' => $password])) {
            if (! $user instanceof User) {
                // Takes as long as a real check, so timing does not show which numbers have accounts.
                Hash::make($password);
            }

            $minutes = Config::integer('identity.lockout.minutes');
            RateLimiter::hit($failuresKey, $minutes * 60);

            if (RateLimiter::attempts($failuresKey) >= Config::integer('identity.lockout.max_failures')) {
                $until = now()->addMinutes($minutes)->getTimestamp();
                Cache::put($lockKey, $until, now()->addMinutes($minutes));
                RateLimiter::clear($failuresKey);

                if ($user instanceof User) {
                    SendSms::dispatch(new AccountLockedSms($user->id))->onQueue(Config::string('sms.otp_queue'));
                }

                throw $this->locked($until);
            }

            throw ValidationException::withMessages(['phone' => Text::get('borrower.login_failed')]);
        }

        RateLimiter::clear($failuresKey);

        // SECURITY.md item 11: moves the stored hash to the current algorithm settings.
        $provider->rehashPasswordIfRequired($user, ['password' => $password]);

        return $user;
    }

    private function locked(int $until): ValidationException
    {
        $minutes = max(1, (int) ceil(($until - now()->getTimestamp()) / 60));

        return ValidationException::withMessages(['phone' => Text::choice('borrower.login_locked', $minutes, ['minutes' => $minutes])]);
    }

    // The number as typed when it is not a valid mobile number, so every input locks the same way.
    private function accountKey(): string
    {
        $input = $this->string('phone')->toString();

        return hash('sha256', ZambianMobile::normalise($input) ?? $input);
    }
}
