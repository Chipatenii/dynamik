<?php

declare(strict_types=1);

namespace App\Http\Support\BorrowerFlows;

use App\Domain\Identity\Data\PendingRegistration;

final readonly class RegistrationFlow
{
    public const KEY = 'borrower.registration';

    public function __construct(
        public PendingRegistration $registration,
        // Null when the email code could not be sent yet. The page then offers a new code.
        public ?string $challengeId,
        // The mobile number comes first, then the email address (PHASES.md P1-R5).
        public bool $phoneConfirmed = false,
    ) {}
}
