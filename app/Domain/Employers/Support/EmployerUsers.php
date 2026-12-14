<?php

declare(strict_types=1);

namespace App\Domain\Employers\Support;

use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;

final class EmployerUsers
{
    // SYSTEM_DESIGN.md section 4: at most max_portal_users active portal users per employer
    // (2 by default, PHASES.md P1-D5).
    public static function hasRoom(Employer $employer): bool
    {
        return self::activeCount($employer) < $employer->max_portal_users;
    }

    public static function activeCount(Employer $employer): int
    {
        return EmployerUser::query()
            ->where('employer_id', $employer->id)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->count();
    }
}
