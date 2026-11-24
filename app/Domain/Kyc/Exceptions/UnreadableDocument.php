<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Exceptions;

use RuntimeException;

final class UnreadableDocument extends RuntimeException
{
    private function __construct(public readonly bool $tooLarge)
    {
        parent::__construct($tooLarge ? 'The image is too large to process.' : 'The file could not be read.');
    }

    public static function unreadable(): self
    {
        return new self(false);
    }

    // More pixels than allowed, refused before decoding.
    public static function tooLarge(): self
    {
        return new self(true);
    }
}
