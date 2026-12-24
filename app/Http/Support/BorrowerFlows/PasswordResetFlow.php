<?php

declare(strict_types=1);

namespace App\Http\Support\BorrowerFlows;

final readonly class PasswordResetFlow
{
    public const KEY = 'borrower.password_reset';

    public function __construct(
        // The number or address typed, which is all the page may show. Never the account's
        // other details, as the visitor has not proved who they are.
        public string $loginName,
        // The account's number, or what was typed when there is no account.
        public string $phone,
        // Null when there is no account. The page looks the same, but nothing goes out.
        public ?int $userId,
        public string $challengeId,
    ) {}
}
