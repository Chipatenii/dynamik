<?php

declare(strict_types=1);

namespace App\Domain\Collections\Jobs;

use App\Domain\Collections\Actions\RemindBorrower;
use App\Domain\Collections\Models\Instalment;
use App\Support\LusakaTime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One repayment's reminder for one day. Holds only its ID and the date.
 */
final class RemindAboutRepayment implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly int $instalmentId, public readonly string $date) {}

    public function handle(RemindBorrower $remind): void
    {
        // A reminder held up past its day is not sent late.
        if ($this->date !== LusakaTime::today()->toDateString()) {
            return;
        }

        // A new schedule may have replaced it since.
        $instalment = Instalment::query()->find($this->instalmentId);

        if ($instalment !== null) {
            $remind->handle($instalment);
        }
    }
}
