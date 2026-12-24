<?php

declare(strict_types=1);

namespace App\Domain\Collections\Exceptions;

use RuntimeException;

/**
 * A repayment that cannot be recorded or reversed. The reason is a message key in
 * lang/en/admin.php.
 */
final class RepaymentRefused extends RuntimeException
{
    /**
     * @param  array<string, string>  $replace
     */
    public function __construct(public readonly string $reason, public readonly array $replace = [])
    {
        parent::__construct($reason);
    }
}
