<?php

declare(strict_types=1);

namespace App\Http\Support\PortalFlows;

use App\Domain\Employers\Data\PendingApplicant;

/**
 * An employer applicant's sign-up, kept encrypted in the session until the SMS code is
 * confirmed (DYN-CR-002, P1-D1).
 */
final readonly class EmployerRegistrationFlow
{
    public const KEY = 'employer.registration';

    public function __construct(
        public PendingApplicant $applicant,
        public string $challengeId,
    ) {}
}
