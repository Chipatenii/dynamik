<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Enums;

enum PayoutStatus: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case Failed = 'failed';
}
