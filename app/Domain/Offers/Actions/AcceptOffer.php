<?php

declare(strict_types=1);

namespace App\Domain\Offers\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Identity\Enums\OtpPurpose;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Otp\OtpChallenge;
use App\Domain\Identity\Support\BorrowerStanding;
use App\Domain\Offers\Exceptions\OfferExpired;
use App\Domain\Offers\Models\Offer;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The borrower accepts the offer with an SMS code. The accepted terms, time, IP address and
 * device are stored (SYSTEM_DESIGN.md section 6.4).
 */
final readonly class AcceptOffer
{
    public function __construct(private AdvanceNotifier $notifier) {}

    /**
     * @param  OtpChallenge  $challenge  The code check VerifyOtp has just passed.
     *
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     * @throws OfferExpired
     */
    public function handle(Advance $advance, User $borrower, OtpChallenge $challenge, string $ip, ?string $userAgent): Advance
    {
        OfferOwner::assert($advance, $borrower);

        if ($challenge->purpose !== OtpPurpose::OfferAcceptance || $challenge->userId !== $borrower->id) {
            throw new AuthorizationException('An offer is accepted only with the borrower\'s own offer code.');
        }

        $moved = AdvanceTransitions::move($advance, AdvanceStatus::Accepted, $borrower->id, null, static function (Advance $locked) use ($ip, $userAgent): void {
            // Suspended or left since applying (Innocent, 24 December 2026).
            if (! BorrowerStanding::mayBorrow($locked->borrower_id)) {
                throw new AdvanceTransitionRefused('This borrower cannot borrow at the moment.');
            }

            $offer = Offer::query()->where('advance_id', $locked->id)->lockForUpdate()->firstOrFail();

            if ($offer->expires_at->isPast()) {
                throw new OfferExpired('This offer has expired.');
            }

            $offer->accepted_at = now()->toImmutable();
            $offer->otp_verified_at = now()->toImmutable();
            $offer->accepted_ip = $ip;
            $offer->accepted_user_agent = $userAgent === null ? null : mb_substr($userAgent, 0, 255);
            $offer->save();
        });

        $this->notifier->moved($moved, AdvanceStatus::Accepted);

        return $moved;
    }
}
