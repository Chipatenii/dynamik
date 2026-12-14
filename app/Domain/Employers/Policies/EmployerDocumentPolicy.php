<?php

declare(strict_types=1);

namespace App\Domain\Employers\Policies;

use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;

final class EmployerDocumentPolicy
{
    // The applicant opens only their own application's files. Staff review comes with P1-D4.
    public function view(User $user, EmployerDocument $document): bool
    {
        return $user->type === UserType::Employer
            && EmployerApplication::query()->whereKey($document->employer_application_id)->value('user_id') === $user->id;
    }

    public function delete(User $user, EmployerDocument $document): bool
    {
        return $this->view($user, $document);
    }
}
