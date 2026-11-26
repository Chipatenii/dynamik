<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\TwoFactor;
use Illuminate\Support\Facades\DB;

/**
 * Checks a code from the staff member's authenticator app, or one of their recovery
 * codes. Each works once. The row is locked, so the same code sent twice at the same
 * moment is accepted only once.
 */
final readonly class UseTwoFactorCode
{
    public function __construct(private TwoFactor $twoFactor) {}

    public function handle(User $user, #[\SensitiveParameter] string $code, bool $recovery): bool
    {
        return DB::transaction(function () use ($user, $code, $recovery): bool {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->two_factor_secret === null || $user->two_factor_confirmed_at === null) {
                return false;
            }

            if ($recovery) {
                $hash = $this->twoFactor->hashRecoveryCode($code);
                $remaining = array_values(array_filter($user->two_factor_recovery_codes ?? [], static fn (string $stored): bool => ! hash_equals($stored, $hash)));

                if (count($remaining) === count($user->two_factor_recovery_codes ?? [])) {
                    return false;
                }

                $user->two_factor_recovery_codes = $remaining;
                $user->save();

                return true;
            }

            $timestep = $this->twoFactor->verify($user->two_factor_secret, $code, $user->two_factor_last_timestep);

            if ($timestep === null) {
                return false;
            }

            $user->two_factor_last_timestep = $timestep;
            $user->save();

            return true;
        });
    }
}
