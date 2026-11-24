<?php

declare(strict_types=1);

namespace App\Http\Support\BorrowerFlows;

// A correct password on a device we do not know yet, waiting for its SMS code.
final readonly class LoginFlow
{
    public const KEY = 'borrower.login';

    public function __construct(
        public int $userId,
        public string $phone,
        public string $challengeId,
    ) {}
}
