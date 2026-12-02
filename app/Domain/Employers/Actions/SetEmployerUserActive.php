<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Exceptions\EmployerUserLimitReached;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Employers\Support\EmployerUsers;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\StaffAccounts;
use Illuminate\Support\Facades\DB;

/**
 * Turns an employer portal login off or on. Turning it off ends its sessions at once
 * (SECURITY.md item 5). Turning it on still keeps the employer to two active users.
 */
final class SetEmployerUserActive
{
    /**
     * @throws EmployerUserLimitReached
     */
    public function handle(EmployerUser $link, bool $active): void
    {
        DB::transaction(function () use ($link, $active): void {
            $employer = Employer::query()->lockForUpdate()->findOrFail($link->employer_id);
            $user = User::query()->lockForUpdate()->findOrFail($link->user_id);

            if ($active && ! $user->is_active && EmployerUsers::activeCount($employer) >= EmployerUsers::MAX_ACTIVE) {
                throw new EmployerUserLimitReached;
            }

            $user->is_active = $active;
            $user->save();

            if (! $active) {
                StaffAccounts::endSessions($user);
            }
        });
    }
}
