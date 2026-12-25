<?php

declare(strict_types=1);

namespace App\Domain\Collections\Jobs;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Models\Instalment;
use App\Support\LusakaTime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;

/**
 * Daily at 08:00 (SYSTEM_DESIGN.md section 7, PHASES.md P2-13): finds the repayments due in
 * 7, 3 and 1 day and today, and queues each one.
 */
final class SendRepaymentReminders implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(): void
    {
        $today = LusakaTime::today();
        /** @var list<int> $days */
        $days = Config::array('advances.reminder_days_before');

        Instalment::query()
            ->select('id')
            ->where('status', InstalmentStatus::Due->value)
            ->whereIn('due_date', array_map(static fn (int $before): string => $today->addDays($before)->toDateString(), $days))
            ->whereIn('advance_id', Advance::query()->withoutGlobalScopes()->select('id')->whereIn('status', [AdvanceStatus::Active->value, AdvanceStatus::Overdue->value]))
            ->chunkById(500, static function (Collection $instalments) use ($today): void {
                foreach ($instalments as $instalment) {
                    RemindAboutRepayment::dispatch($instalment->id, $today->toDateString());
                }
            });
    }
}
