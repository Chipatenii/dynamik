<?php

declare(strict_types=1);

namespace App\Domain\Applications\Policies;

use App\Domain\Applications\Enums\AdvanceDocumentType;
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

    // SYSTEM_DESIGN.md section 6.8. The employer opens the files only while it is reviewing the
    // advance, and never a bank statement, as it shows other loans. Payslips and bank
    // statements show a salary, so among staff only loan officers, who decide on it, open them
    // (CLAUDE.md section 6, rule 13). The letter or form is for all staff who see the advance.
    public function viewDocument(User $user, Advance $advance, AdvanceDocumentType $type): bool
    {
        if ($user->type === UserType::Employer) {
            return $type !== AdvanceDocumentType::BankStatement
                && $advance->status === AdvanceStatus::EmployerReview
                && $this->reviewAsEmployer($user, $advance);
        }

        return $user->type === UserType::Staff
            && $this->view($user, $advance)
            && ($type === AdvanceDocumentType::PreApprovalForm || $user->can(StaffPermission::ReviewAdvances->value));
    }
}
