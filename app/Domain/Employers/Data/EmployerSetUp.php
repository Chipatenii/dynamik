<?php

declare(strict_types=1);

namespace App\Domain\Employers\Data;

use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Models\User;

/**
 * The employer created from an application, and the second contact's new login, if one
 * was made, so they can be sent a link to set their password.
 */
final readonly class EmployerSetUp
{
    public function __construct(
        public Employer $employer,
        public ?User $newContact,
    ) {}
}
