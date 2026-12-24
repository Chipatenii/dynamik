<?php

declare(strict_types=1);

namespace App\Domain\Collections\Jobs;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Support\LusakaTime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Collection;

/**
 * Daily at 00:15 (SYSTEM_DESIGN.md section 7): finds direct settlement advances past their
 * due date and queues each one.
 */
final class MarkOverdueAdvances implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(): void
    {
        Advance::query()->withoutGlobalScopes()
            ->select('id')
            ->where('repayment_method', RepaymentMethod::DirectSettlement->value)
            ->whereIn('status', [AdvanceStatus::Active->value, AdvanceStatus::Overdue->value])
            ->whereDate('final_repayment_date', '<', LusakaTime::today()->toDateString())
            ->chunkById(500, static function (Collection $advances): void {
                foreach ($advances as $advance) {
                    ChargeOverdueAdvance::dispatch($advance->id);
                }
            });
    }
}
