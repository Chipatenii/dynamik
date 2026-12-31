<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\BorrowerStanding;
use App\Domain\Offers\Actions\OfferOwner;
use App\Domain\Payouts\Enums\PayoutChannel;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Domain\Payouts\Jobs\ProcessPayout;
use App\Domain\Payouts\Models\Payout;
use App\Domain\Payouts\Models\PayoutAccount;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

/**
 * The borrower taps "Get paid" (SYSTEM_DESIGN.md sections 6.2 and 6.4). Idempotent: one
 * payout at a time per advance, guarded by a unique index, so a double tap never pays twice.
 * Every attempt carries the advance's one fixed reference, retries included (section 6.5). Also the retry after a failed payout. No ledger entry is written here: money
 * is recorded only when the payout is confirmed.
 */
final readonly class RequestPayout
{
    public function __construct(private AdvanceNotifier $notifier) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     * @throws PayoutRefused
     */
    public function handle(Advance $advance, User $borrower): Payout
    {
        OfferOwner::assert($advance, $borrower);

        $payout = null;

        $moved = AdvanceTransitions::move($advance, AdvanceStatus::PayingOut, $borrower->id, null, static function (Advance $locked) use ($borrower, &$payout): void {
            // Suspended or left since applying (Innocent, 24 December 2026).
            if (! BorrowerStanding::mayBorrow($locked->borrower_id)) {
                throw new AdvanceTransitionRefused('This borrower cannot borrow at the moment.');
            }

            $account = PayoutAccount::query()->where('borrower_id', $locked->borrower_id)->whereNull('replaced_at')->first();

            if ($account === null) {
                throw new PayoutRefused('payout_account_missing');
            }

            // Accounts check a new number before they send the money, so the borrower does not
            // wait for it here (Innocent, 31 December 2026).
            if (! $account->mayRequestPayout()) {
                throw new PayoutRefused('payout_account_not_yours');
            }

            $attempt = (int) Payout::query()->where('advance_id', $locked->id)->max('attempt') + 1;
            // Made once, on the first tap, and kept for every retry.
            $locked->payout_reference ??= (string) Str::ulid();

            $payout = Payout::query()->create([
                'advance_id' => $locked->id,
                'payout_account_id' => $account->id,
                'attempt' => $attempt,
                'idempotency_key' => $locked->payout_reference,
                'channel' => PayoutChannel::Manual,
                // The amount less the application fee, which does not change with the payout date.
                'amount_ngwee' => (int) $locked->payout_amount_ngwee,
                'requested_by' => $borrower->id,
                'requested_at' => now(),
            ]);
        }, from: [AdvanceStatus::Accepted, AdvanceStatus::PayoutFailed]);

        if (! $payout instanceof Payout) {
            throw new PayoutRefused('payout_account_missing');
        }

        ProcessPayout::dispatch($payout->id)->afterCommit();
        $this->notifier->moved($moved, AdvanceStatus::PayingOut);

        return $payout;
    }
}
