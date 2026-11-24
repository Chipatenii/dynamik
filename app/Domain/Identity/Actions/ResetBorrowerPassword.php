<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use Illuminate\Support\Str;

/**
 * Sets a new password after an SMS code check. The new hash also forgets every
 * remembered device, and the new remember token ends "remember me" logins.
 */
final class ResetBorrowerPassword
{
    public function handle(User $user, #[\SensitiveParameter] string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'remember_token' => Str::random(60),
        ])->save();
    }
}
