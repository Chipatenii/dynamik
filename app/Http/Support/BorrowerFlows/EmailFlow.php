<?php

declare(strict_types=1);

namespace App\Http\Support\BorrowerFlows;

// A logged-in borrower's new email address, waiting for its code (PHASES.md P1-R5).
final readonly class EmailFlow
{
    public const KEY = 'borrower.email';

    public function __construct(
        public string $email,
        public string $challengeId,
    ) {}
}
