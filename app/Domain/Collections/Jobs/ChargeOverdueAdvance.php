<?php

declare(strict_types=1);

namespace App\Domain\Collections\Jobs;

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Actions\MarkAdvanceOverdue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One late advance. Holds only its ID.
 */
final class ChargeOverdueAdvance implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly int $advanceId) {}

    public function handle(MarkAdvanceOverdue $mark): void
    {
        $mark->handle(Advance::query()->withoutGlobalScopes()->findOrFail($this->advanceId));
    }
}
