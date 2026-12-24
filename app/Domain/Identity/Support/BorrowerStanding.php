<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use Carbon\CarbonImmutable;

/**
 * Whether a borrower may still be lent money (SYSTEM_DESIGN.md section 6.1). Checked at every
 * step up to the payout, as an account can be suspended or marked as left after applying. The
 * row is locked, so it cannot change before the step is saved.
 */
final class BorrowerStanding
{
    public static function mayBorrow(int $borrowerId): bool
    {
        return self::locked($borrowerId)->account_status === AccountStatus::Active;
    }

    /**
     * Money already sent by the day borrowing stopped still has to be recorded.
     */
    public static function mayHaveBeenPaidOn(int $borrowerId, CarbonImmutable $paidOn): bool
    {
        $borrower = self::locked($borrowerId);

        return $borrower->account_status === AccountStatus::Active
            || ($borrower->borrowing_stopped_on !== null && $paidOn->toDateString() <= $borrower->borrowing_stopped_on->toDateString());
    }

    private static function locked(int $borrowerId): Borrower
    {
        return Borrower::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($borrowerId);
    }
}
