<?php

declare(strict_types=1);

namespace App\Domain\Offers\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Offers\Models\Offer;

/**
 * Closes an offer not accepted within 24 hours (SYSTEM_DESIGN.md sections 6.2 and 7,
 * ExpireOffers). Refused for an offer still in time, so an early or repeated run does nothing.
 */
final readonly class ExpireOffer
{
    public function __construct(private AdvanceNotifier $notifier) {}

    /**
     * @throws AdvanceTransitionRefused
     */
    public function handle(Advance $advance): Advance
    {
        $moved = AdvanceTransitions::move($advance, AdvanceStatus::Expired, null, null, static function (Advance $locked): void {
            $offer = Offer::query()->where('advance_id', $locked->id)->lockForUpdate()->firstOrFail();

            if (! $offer->expires_at->isPast()) {
                throw new AdvanceTransitionRefused('This offer is still in time.');
            }

            $offer->expired_at = now()->toImmutable();
            $offer->save();
        });

        $this->notifier->moved($moved, AdvanceStatus::Expired);

        return $moved;
    }
}
