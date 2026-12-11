<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Enums;

/**
 * Where advances are paid (SYSTEM_DESIGN.md section 4, payout_accounts).
 */
enum MobileMoneyProvider: string
{
    case Mtn = 'mtn';
    case Airtel = 'airtel';
    case Zamtel = 'zamtel';
}
