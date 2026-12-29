<?php

declare(strict_types=1);

namespace App\Domain\Applications\Exceptions;

use RuntimeException;

// A file sent with an application stays with it.
final class DocumentSubmitted extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This file was already submitted with an application.');
    }
}
