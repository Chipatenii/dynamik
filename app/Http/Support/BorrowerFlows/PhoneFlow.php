<?php

declare(strict_types=1);

namespace App\Http\Support\BorrowerFlows;

// A borrower's mobile number waiting for its code, from sign-up or later (PHASES.md P1-R5).
final readonly class PhoneFlow
{
    public const KEY = 'borrower.phone';

    public function __construct(
        public string $phone,
        public string $challengeId,
    ) {}
}
