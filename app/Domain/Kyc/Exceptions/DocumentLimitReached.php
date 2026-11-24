<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Exceptions;

use RuntimeException;

final class DocumentLimitReached extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This document type already has all the files it allows.');
    }
}
