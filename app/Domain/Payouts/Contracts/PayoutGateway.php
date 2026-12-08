<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Contracts;

use App\Domain\Payouts\Models\Payout;

/**
 * Sends a payout (SYSTEM_DESIGN.md section 6.5). The manual adapter puts it in the accounts
 * queue; the ZynlePay adapter (PHASES.md P1-C7) will send it by API. Advance code is the
 * same for both.
 */
interface PayoutGateway
{
    public function send(Payout $payout): void;
}
