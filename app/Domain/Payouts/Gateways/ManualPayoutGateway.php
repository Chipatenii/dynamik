<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Gateways;

use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Payouts\Contracts\PayoutGateway;
use App\Domain\Payouts\Models\Payout;

/**
 * Until ZynlePay is live: the payout waits in the accounts queue, Accounts send the money
 * from Dynamik's mobile money account and record the reference (SYSTEM_DESIGN.md
 * section 6.5). Sending here only tells Accounts it is waiting.
 */
final readonly class ManualPayoutGateway implements PayoutGateway
{
    public function __construct(private AdvanceNotifier $notifier) {}

    public function send(Payout $payout): void
    {
        $this->notifier->payoutQueued($payout);
    }
}
