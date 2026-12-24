<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Jobs;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\EmployerPayments\Models\EmployerBalanceEntry;
use App\Support\LusakaTime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Daily at 07:00 (SYSTEM_DESIGN.md section 7, PHASES.md P2-E4): finds the past paydays an
 * employer still owes or has not answered, and queues each one.
 */
final class CheckEmployerRemittances implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(): void
    {
        DeductionSchedule::query()
            ->whereDate('payday', '<', LusakaTime::today()->toDateString())
            ->whereNull('held_at')
            ->where(static function (Builder $query): void {
                // Fixed SQL with no input, so no bindings are needed.
                $query->whereIn('id', DeductionSchedule::query()->withoutGlobalScopes()->select('deduction_schedules.id')
                    ->joinSub(EmployerBalanceEntry::query()->withoutGlobalScopes()->select('employer_id', 'payday')->groupBy('employer_id', 'payday')->havingRaw('SUM(amount_ngwee) > 0'), 'owing', static function ($join): void {
                        $join->on('owing.employer_id', '=', 'deduction_schedules.employer_id')->on('owing.payday', '=', 'deduction_schedules.payday');
                    }))
                    // Unanswered lists get two alerts, then staff follow them up.
                    ->orWhere(static fn (Builder $unanswered): Builder => $unanswered->whereNull('final_alert_at')
                        ->whereHas('lines', static fn (Builder $lines): Builder => $lines->whereDoesntHave('confirmation')));
            })
            ->select('id')
            ->chunkById(200, static function ($schedules): void {
                foreach ($schedules as $schedule) {
                    ChaseEmployerRemittance::dispatch($schedule->id);
                }
            });
    }
}
