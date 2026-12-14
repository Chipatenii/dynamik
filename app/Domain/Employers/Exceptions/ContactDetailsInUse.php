<?php

declare(strict_types=1);

namespace App\Domain\Employers\Exceptions;

use RuntimeException;

/**
 * The second contact's email address or mobile number already belongs to another Dynamik
 * account. Email addresses and mobile numbers are unique across every account.
 */
final class ContactDetailsInUse extends RuntimeException
{
    /**
     * @param  'email'|'phone'  $field
     */
    public function __construct(public readonly string $field)
    {
        parent::__construct("The contact's {$field} is used by another account.");
    }
}
