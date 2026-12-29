<?php

declare(strict_types=1);

namespace App\Http\Support\BorrowerFlows;

use App\Domain\Identity\Data\PendingRegistration;

final readonly class RegistrationFlow
{
    // Renamed when the email step moved first, so a sign-up half done at that deploy starts again.
    public const KEY = 'borrower.sign_up';

    public function __construct(
        public PendingRegistration $registration,
        // For the email address, or the mobile number while email codes are switched off.
        public string $challengeId,
    ) {}
}
