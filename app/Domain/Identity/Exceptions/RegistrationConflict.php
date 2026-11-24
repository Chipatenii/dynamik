<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

// The mobile number or NRC was registered while this sign-up waited for its code.
final class RegistrationConflict extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The mobile number or NRC is already registered.');
    }
}
