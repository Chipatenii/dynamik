<?php

declare(strict_types=1);

namespace App\Domain\Collections\Jobs;

use App\Domain\Collections\Actions\BuildDeductionSchedule;
use App\Domain\Employers\Models\Employer;
use App\Support\LusakaTime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One employer's deduction list for one payday. Holds only IDs and the date.
 */
final class BuildEmployerDeductionSchedule implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly int $employerId, public readonly string $payday) {}

    public function handle(BuildDeductionSchedule $build): void
    {
        $employer = Employer::query()->find($this->employerId);
        $payday = LusakaTime::parseDate($this->payday);

        if ($employer !== null && $payday !== null) {
            $build->handle($employer, $payday);
        }
    }
}
