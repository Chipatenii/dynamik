<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Mail\PortalAccountLocked;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\LoginLockout;
use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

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
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => Text::get(Portal::fromRequest($this)->lang('email_required')),
            'email.string' => Text::get(Portal::fromRequest($this)->lang('email_required')),
            'email.max' => Text::get(Portal::fromRequest($this)->lang('login_failed')),
            'password.required' => Text::get(Portal::fromRequest($this)->lang('password_required')),
            'password.string' => Text::get(Portal::fromRequest($this)->lang('password_required')),
            'password.max' => Text::get(Portal::fromRequest($this)->lang('login_failed')),
        ];
    }

    /**
     * Checks the email and password against this portal's accounts only: staff at /admin,
     * employer users at /employer (SECURITY.md item 2).
     * After 5 failures the account is locked for 15 minutes and its holder gets an
     * email. Unknown addresses lock the same way, so the answer never shows whether an
     * account exists. Disabled accounts fail like a wrong password.
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $portal = Portal::fromRequest($this);
        $email = strtolower(trim($this->string('email')->toString()));
        $lockout = LoginLockout::for($portal->value, $email);
        $lockedUntil = $lockout->lockedUntil();

        if ($lockedUntil !== null) {
            throw $this->locked($lockedUntil);
        }

        $provider = $portal->provider();
        $password = $this->string('password')->toString();
        $user = $provider->retrieveByCredentials(['email' => $email]);
        $valid = $user instanceof User && $provider->validateCredentials($user, ['password' => $password]);

        if (! $user instanceof User) {
            // Takes as long as a real check, so timing does not show which addresses have accounts.
            Hash::make($password);
        }

        if (! $valid || ! $user->is_active) {
            $until = $lockout->recordFailure();

            if ($until === null) {
                throw ValidationException::withMessages(['email' => Text::get(Portal::fromRequest($this)->lang('login_failed'))]);
            }

            if ($user instanceof User && $user->email !== null) {
                $this->tellHolder($user, $portal);
            }

            throw $this->locked($until);
        }

        $lockout->clear();
        $provider->rehashPasswordIfRequired($user, ['password' => $password]);

        return $user;
    }

    private function tellHolder(User $user, Portal $portal): void
    {
        try {
            Mail::to((string) $user->email)->send(new PortalAccountLocked(
                $user->name,
                Config::integer('identity.lockout.max_failures'),
                Config::integer('identity.lockout.minutes'),
                $portal,
            ));
        } catch (Throwable $exception) {
            // The lock still applies if the email cannot be sent.
            report($exception);
        }
    }

    private function locked(int $until): ValidationException
    {
        $minutes = LoginLockout::minutesLeft($until);

        return ValidationException::withMessages(['email' => Text::choice(Portal::fromRequest($this)->lang('login_locked'), $minutes, ['minutes' => $minutes])]);
    }
}
