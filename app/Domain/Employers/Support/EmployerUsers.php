<?php

declare(strict_types=1);

namespace App\Domain\Employers\Support;

use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;

final class EmployerUsers
{
    // SYSTEM_DESIGN.md section 4: at most two active portal users per employer.
    public const MAX_ACTIVE = 2;

    public static function activeCount(Employer $employer): int
    {
        return EmployerUser::query()
            ->where('employer_id', $employer->id)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->count();
    }
}
