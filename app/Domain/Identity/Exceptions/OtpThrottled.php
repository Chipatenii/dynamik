<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

final class OtpThrottled extends RuntimeException
{
    private function __construct(
        public readonly bool $tooSoon,
        public readonly int $retryAfterSeconds,
    ) {
        parent::__construct($tooSoon ? 'A new code was asked for too soon.' : 'Too many codes were asked for.');
    }

    // Inside the 60 second wait between codes.
    public static function tooSoon(int $retryAfterSeconds): self
    {
        return new self(true, $retryAfterSeconds);
    }

    // Over the limit for the number or the visitor in the 15 minute window.
    public static function tooMany(int $retryAfterSeconds): self
    {
        return new self(false, $retryAfterSeconds);
    }
}
