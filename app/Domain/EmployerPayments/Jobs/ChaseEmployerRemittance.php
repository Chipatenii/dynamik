<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Jobs;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\EmployerPayments\Actions\ChaseRemittance;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One employer's unpaid payday. Holds only the deduction list's ID.
 */
final class ChaseEmployerRemittance implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly int $scheduleId) {}

    public function handle(ChaseRemittance $chase): void
    {
        $chase->handle(DeductionSchedule::query()->withoutGlobalScopes()->findOrFail($this->scheduleId));
    }
}
