<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\TwoFactor;

/**
 * Turns on 2FA once the staff member has proved their app shows the right code. Returns
 * the new recovery codes, which are shown once and stored only as hashes.
 */
final readonly class ConfirmTwoFactor
{
    public function __construct(private TwoFactor $twoFactor) {}

    /**
     * @return list<string>
     */
    public function handle(User $user, #[\SensitiveParameter] string $secret, int $timestep): array
    {
        $codes = $this->twoFactor->newRecoveryCodes();

        $user->two_factor_secret = $secret;
        $user->two_factor_recovery_codes = array_map($this->twoFactor->hashRecoveryCode(...), $codes);
        $user->two_factor_confirmed_at = now();
        $user->two_factor_last_timestep = $timestep;
        $user->save();

        return $codes;
    }
}
