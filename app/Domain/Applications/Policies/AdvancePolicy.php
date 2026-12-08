<?php

declare(strict_types=1);

namespace App\Domain\Applications\Policies;

use App\Domain\Applications\Models\Advance;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;

final class AdvancePolicy
{
    // A borrower sees only their own advances (CLAUDE.md section 6, rule 4); staff need
    // the view advances permission.
    public function view(User $user, Advance $advance): bool
    {
        return match ($user->type) {
            UserType::Borrower => Borrower::query()->withoutGlobalScopes()->whereKey($advance->borrower_id)->value('user_id') === $user->id,
            UserType::Staff => $user->can(StaffPermission::ViewAdvances->value),
            default => false,
        };
    }
}
