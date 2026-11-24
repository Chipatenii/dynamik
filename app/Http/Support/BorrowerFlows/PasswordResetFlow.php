<?php

declare(strict_types=1);

namespace App\Http\Support\BorrowerFlows;

final readonly class PasswordResetFlow
{
    public const KEY = 'borrower.password_reset';

    public function __construct(
        public string $phone,
        // Null when the number has no account. The page looks the same, but no SMS goes out.
        public ?int $userId,
        public string $challengeId,
    ) {}
}
