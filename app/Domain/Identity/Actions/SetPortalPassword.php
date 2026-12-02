<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\StaffAccounts;
use Illuminate\Support\Str;

/**
 * Saves the password a staff or employer user chose from their emailed link. Following the
 * link proves they own the address, and every other session they had is ended.
 */
final class SetPortalPassword
{
    public function handle(User $user, #[\SensitiveParameter] string $password): void
    {
        $user->password = $password;
        $user->email_verified_at ??= now();
        $user->setRememberToken(Str::random(60));
        $user->save();

        StaffAccounts::endSessions($user);
    }
}
