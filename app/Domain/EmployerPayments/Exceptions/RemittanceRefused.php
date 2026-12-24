<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Exceptions;

use RuntimeException;

/**
 * An employer payment or proof that cannot be saved, or a hold that cannot be lifted. The
 * reason is a message key in lang/en/admin.php, or in lang/en/employer.php for a proof.
 */
final class RemittanceRefused extends RuntimeException
{
    /**
     * @param  array<string, string>  $replace
     */
    public function __construct(public readonly string $reason, public readonly array $replace = [])
    {
        parent::__construct($reason);
    }
}
