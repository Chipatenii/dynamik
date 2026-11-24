<?php

declare(strict_types=1);

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;

final class BorrowerPolicy
{
    // A borrower sees only their own record (CLAUDE.md section 6, rule 4).
    public function view(User $user, Borrower $borrower): bool
    {
        return $user->type === UserType::Borrower && $borrower->user_id === $user->id;
    }

    // A borrower adds KYC documents only to their own record.
    public function update(User $user, Borrower $borrower): bool
    {
        return $this->view($user, $borrower);
    }
}
