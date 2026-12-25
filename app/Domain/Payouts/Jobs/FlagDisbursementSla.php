<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Jobs;

use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Payouts\Enums\PayoutStatus;
use App\Domain\Payouts\Models\Payout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Hourly (SYSTEM_DESIGN.md section 7, PHASES.md P2-13): emails Accounts once about each
 * payout still not recorded 24 hours after the borrower tapped "Get paid".
 */
final class FlagDisbursementSla implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(AdvanceNotifier $notifier): void
    {
        Payout::query()
            ->select('id')
            ->where('status', PayoutStatus::Requested->value)
            ->whereNull('late_alert_at')
            ->where('requested_at', '<=', now()->subHours(Config::integer('advances.disbursement_sla_hours')))
            ->chunkById(200, static function (Collection $payouts) use ($notifier): void {
                foreach ($payouts as $payout) {
                    DB::transaction(static function () use ($payout, $notifier): void {
                        $locked = Payout::query()->lockForUpdate()->findOrFail($payout->id);

                        if ($locked->status === PayoutStatus::Requested && $locked->late_alert_at === null) {
                            $locked->late_alert_at = now()->toImmutable();
                            $locked->save();
                            $notifier->payoutLate($locked);
                        }
                    });
                }
            });
    }
}
