<?php

declare(strict_types=1);

namespace App\Domain\Offers\Jobs;

use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Offers\Actions\ExpireOffer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Expires one offer. If the borrower accepted it in the meantime, the move is refused and
 * nothing changes.
 */
final class ExpireAdvanceOffer implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly int $advanceId) {}

    public function handle(ExpireOffer $expire): void
    {
        $advance = Advance::query()->withoutGlobalScopes()->find($this->advanceId);

        if ($advance === null) {
            return;
        }

        try {
            $expire->handle($advance);
        } catch (AdvanceTransitionRefused) {
            // Accepted, withdrawn or already expired.
        }
    }
}
