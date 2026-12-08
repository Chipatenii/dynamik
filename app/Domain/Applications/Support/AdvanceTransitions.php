<?php

declare(strict_types=1);

namespace App\Domain\Applications\Support;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Runs one advance move from SYSTEM_DESIGN.md section 6.2 (section 6.4): in a transaction,
 * with the advance row locked, the move checked against AdvanceStatus, the action's own
 * changes (ledger entries included) and an advance_events row, all saved together.
 */
final class AdvanceTransitions
{
    /**
     * @param  Closure(Advance): void  $apply  The action's own changes, made on the locked row.
     * @param  list<AdvanceStatus>|null  $from  Moves that belong to one starting state only.
     *
     * @throws AdvanceTransitionRefused
     */
    public static function move(Advance $advance, AdvanceStatus $to, ?int $actorId, ?string $reason, Closure $apply, ?array $from = null): Advance
    {
        return DB::transaction(function () use ($advance, $to, $actorId, $reason, $apply, $from): Advance {
            $locked = Advance::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($advance->id);
            $was = $locked->status;

            if (! $was->canMoveTo($to) || ($from !== null && ! in_array($was, $from, true))) {
                throw new AdvanceTransitionRefused("An advance cannot move from {$was->value} to {$to->value}.");
            }

            $apply($locked);
            $locked->status = $to;
            $locked->save();

            AdvanceEvent::query()->create([
                'advance_id' => $locked->id,
                'from_status' => $was,
                'to_status' => $to,
                'actor_id' => $actorId,
                'reason' => $reason,
            ]);

            return $locked;
        });
    }
}
