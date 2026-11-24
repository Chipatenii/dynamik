<?php

declare(strict_types=1);

namespace App\Http\Support\BorrowerFlows;

use App\Domain\Identity\Data\PendingRegistration;

final readonly class RegistrationFlow
{
    public const KEY = 'borrower.registration';

    public function __construct(
        public PendingRegistration $registration,
        public string $challengeId,
    ) {}
}
