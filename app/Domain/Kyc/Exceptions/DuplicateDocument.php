<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Exceptions;

use RuntimeException;

// The same file, by its SHA-256 hash, was already uploaded by this borrower.
final class DuplicateDocument extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This file was already uploaded.');
    }
}
