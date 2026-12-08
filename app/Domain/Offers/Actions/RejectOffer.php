<?php

declare(strict_types=1);

namespace App\Domain\Offers\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Identity\Models\User;
use App\Domain\Offers\Models\Offer;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The borrower turns the offer down, and the advance is withdrawn (SYSTEM_DESIGN.md
 * section 6.2).
 */
final readonly class RejectOffer
{
    public function __construct(private AdvanceNotifier $notifier) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     */
    public function handle(Advance $advance, User $borrower): Advance
    {
        OfferOwner::assert($advance, $borrower);

        $moved = AdvanceTransitions::move($advance, AdvanceStatus::Withdrawn, $borrower->id, null, static function (Advance $locked): void {
            $offer = Offer::query()->where('advance_id', $locked->id)->lockForUpdate()->firstOrFail();
            $offer->withdrawn_at = now()->toImmutable();
            $offer->save();
        });

        $this->notifier->moved($moved, AdvanceStatus::Withdrawn);

        return $moved;
    }
}
