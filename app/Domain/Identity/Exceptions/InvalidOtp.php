<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

final class InvalidOtp extends RuntimeException
{
    public const WRONG = 'wrong';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    private function __construct(public readonly string $reason)
    {
        parent::__construct("The SMS code was not accepted ({$reason}).");
    }

    public static function wrong(): self
    {
        return new self(self::WRONG);
    }

    public static function expired(): self
    {
        return new self(self::EXPIRED);
    }

    // Too many wrong tries, so the code no longer works.
    public static function cancelled(): self
    {
        return new self(self::CANCELLED);
    }
}
