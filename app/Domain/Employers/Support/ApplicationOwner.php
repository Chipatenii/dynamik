<?php

declare(strict_types=1);

namespace App\Domain\Employers\Support;

use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Checked in each applicant action as well as by the policy, so the rule holds whoever
 * calls it (CLAUDE.md section 6, rule 4).
 */
final class ApplicationOwner
{
    /**
     * @throws AuthorizationException
     */
    public static function assert(EmployerApplication $application, User $applicant): void
    {
        if ($application->user_id !== $applicant->id) {
            throw new AuthorizationException('Applicants can act only on their own application.');
        }
    }
}
