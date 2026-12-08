<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Enums;

/**
 * How a payout is sent (SYSTEM_DESIGN.md section 6.5). Manual until the ZynlePay adapter
 * (PHASES.md P1-C7) is switched on.
 */
enum PayoutChannel: string
{
    case Manual = 'manual';
}
