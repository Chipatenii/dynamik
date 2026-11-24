<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Exceptions;

use RuntimeException;

// Documents cannot change while KYC is under review or once it is approved.
final class KycLocked extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('KYC documents cannot be changed in this state.');
    }
}
