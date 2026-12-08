<?php

declare(strict_types=1);

namespace App\Domain\Offers\Actions;

use App\Domain\Applications\Models\Advance;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Checked in each borrower action as well as by the policy, so the rule holds whoever
 * calls it (CLAUDE.md section 6, rule 4).
 */
final class OfferOwner
{
    /**
     * @throws AuthorizationException
     */
    public static function assert(Advance $advance, User $borrower): void
    {
        $ownerId = Borrower::query()->withoutGlobalScopes()->whereKey($advance->borrower_id)->value('user_id');

        if ($ownerId !== $borrower->id) {
            throw new AuthorizationException('Borrowers can act only on their own advances.');
        }
    }
}
