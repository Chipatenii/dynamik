<?php

declare(strict_types=1);

namespace App\Domain\Offers\Jobs;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Offers\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Every 15 minutes (SYSTEM_DESIGN.md section 7): finds offers past their 24 hours and
 * queues each one to expire on its own.
 */
final class ExpireOffers implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(): void
    {
        Advance::query()->withoutGlobalScopes()
            ->where('status', AdvanceStatus::Offered->value)
            ->whereIn('id', Offer::query()->select('advance_id')->where('expires_at', '<=', now()))
            ->pluck('id')
            ->each(static function (mixed $id): void {
                if (is_int($id)) {
                    ExpireAdvanceOffer::dispatch($id);
                }
            });
    }
}
