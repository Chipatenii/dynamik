<?php

declare(strict_types=1);

namespace App\Domain\Applications\Policies;

use App\Domain\Applications\Enums\AdvanceDocument;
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

    // A payslip shows a salary, so among staff only loan officers, who decide on it, open it
    // (CLAUDE.md section 6, rule 13). The pre-approval form is for all staff who see the
    // advance (SYSTEM_DESIGN.md section 6.8).
    public function viewDocument(User $user, Advance $advance, AdvanceDocument $document): bool
    {
        return $user->type === UserType::Staff
            && $this->view($user, $advance)
            && ($document !== AdvanceDocument::Payslip || $user->can(StaffPermission::ReviewAdvances->value));
    }
}
