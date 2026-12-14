<?php

declare(strict_types=1);

namespace App\Domain\Employers\Policies;

use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;

final class EmployerApplicationPolicy
{
    // An applicant sees and changes only their own application (CLAUDE.md section 6, rule 4).
    // Staff review comes with P1-D4.
    public function view(User $user, EmployerApplication $application): bool
    {
        return $user->type === UserType::Employer && $application->user_id === $user->id;
    }

    public function update(User $user, EmployerApplication $application): bool
    {
        return $this->view($user, $application);
    }
}
