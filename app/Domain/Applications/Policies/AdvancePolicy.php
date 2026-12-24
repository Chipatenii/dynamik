<?php

declare(strict_types=1);

namespace App\Domain\Applications\Policies;

use App\Domain\Applications\Enums\AdvanceDocument;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Employers\Models\EmployerUser;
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

    // Any active portal user of the borrower's own employer, HR or payroll (Innocent,
    // 24 December 2026).
    public function reviewAsEmployer(User $user, Advance $advance): bool
    {
        return $user->type === UserType::Employer
            && $user->is_active
            && EmployerUser::query()->where('user_id', $user->id)->where('employer_id', $advance->employer_id)->exists();
    }

    // The employer opens the files only while it is reviewing the advance. A payslip shows a salary, so among staff only loan officers, who decide on it, open it
    // (CLAUDE.md section 6, rule 13). The pre-approval form is for all staff who see the
    // advance (SYSTEM_DESIGN.md section 6.8).
    public function viewDocument(User $user, Advance $advance, AdvanceDocument $document): bool
    {
        if ($user->type === UserType::Employer) {
            return $advance->status === AdvanceStatus::EmployerReview && $this->reviewAsEmployer($user, $advance);
        }

        return $user->type === UserType::Staff
            && $this->view($user, $advance)
            && ($document !== AdvanceDocument::Payslip || $user->can(StaffPermission::ReviewAdvances->value));
    }
}
