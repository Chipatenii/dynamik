<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\StaffAccounts;
use Illuminate\Support\Facades\DB;

/**
 * For a staff member or an employer portal user who lost their phone: removes their 2FA
 * and ends their sessions, so they set up a new authenticator app at their next login.
 * Admin only. The activity log records the change to two_factor_confirmed_at.
 */
final class ResetTwoFactor
{
    public function handle(User $member): void
    {
        DB::transaction(function () use ($member): void {
            $member = User::query()->lockForUpdate()->findOrFail($member->id);
            $member->two_factor_secret = null;
            $member->two_factor_recovery_codes = null;
            $member->two_factor_confirmed_at = null;
            $member->two_factor_last_timestep = null;
            $member->save();

            StaffAccounts::endSessions($member);
        });
    }
}
