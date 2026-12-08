<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Jobs;

use App\Domain\Payouts\Contracts\PayoutGateway;
use App\Domain\Payouts\Enums\PayoutStatus;
use App\Domain\Payouts\Models\Payout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Queued on "Get paid" (SYSTEM_DESIGN.md section 7). Holds only the payout's ID, and does
 * nothing if the payout is no longer waiting, so a rerun never sends twice.
 */
final class ProcessPayout implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly int $payoutId) {}

    public function handle(PayoutGateway $gateway): void
    {
        $payout = Payout::query()->find($this->payoutId);

        if ($payout === null || $payout->status !== PayoutStatus::Requested) {
            return;
        }

        $gateway->send($payout);
    }
}
