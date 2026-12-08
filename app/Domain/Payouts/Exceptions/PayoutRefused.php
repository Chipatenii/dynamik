<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Exceptions;

use RuntimeException;

/**
 * A payout step that cannot go ahead, with a reason key in lang/en for the message.
 */
final class PayoutRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
