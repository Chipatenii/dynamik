<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Runs one account move from SYSTEM_DESIGN.md section 6.1 in a transaction, with the
 * borrower row locked and the move checked against AccountStatus::canMoveTo(). Any other
 * move is refused.
 */
final class AccountTransitions
{
    /**
     * Some moves belong to one actor only: the employer rejects only while the account
     * waits for them, and Dynamik rejects only after the employer confirmed. Those
     * actions pass the status they must start from.
     *
     * @param  Closure(Borrower): void  $apply  Sets the fields that go with the move.
     *
     * @throws AccountTransitionRefused
     */
    public static function move(Borrower $borrower, AccountStatus $to, Closure $apply, ?AccountStatus $from = null): Borrower
    {
        return DB::transaction(function () use ($borrower, $to, $apply, $from): Borrower {
            $locked = Borrower::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($borrower->id);

            if (! $locked->account_status->canMoveTo($to) || ($from !== null && $locked->account_status !== $from)) {
                throw new AccountTransitionRefused("An account cannot move from {$locked->account_status->value} to {$to->value}.");
            }

            $apply($locked);
            $locked->account_status = $to;
            $locked->save();

            return $locked;
        });
    }
}
