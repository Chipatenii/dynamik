<?php

declare(strict_types=1);

namespace App\Http\Support\PortalFlows;

use App\Domain\Employers\Data\PendingApplicant;

/**
 * An employer applicant's sign-up, kept encrypted in the session until a code is
 * confirmed (DYN-CR-002, P1-D1).
 */
final readonly class EmployerRegistrationFlow
{
    public const KEY = 'employer.registration';

    public function __construct(
        public PendingApplicant $applicant,
        /** @var non-empty-list<string> One code by email and one by SMS, or only one of them. */
        public array $challengeIds,
        // Which of the two went out, for the text on the code page.
        public bool $smsSent,
        public bool $emailSent,
    ) {}
}
