<?php

declare(strict_types=1);

namespace App\Domain\Collections\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Enums\RepaymentRequestStatus;
use App\Domain\Collections\Enums\RepaymentRequestType;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\RepaymentRequest;
use App\Domain\Collections\Support\RepaymentChoices;
use App\Domain\Identity\Models\User;
use App\Domain\Offers\Actions\OfferOwner;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The borrower chooses what to repay (SYSTEM_DESIGN.md sections 5.9 and 5.10). It tells
 * Accounts what to expect and changes nothing on the advance. A new choice replaces the last.
 */
final readonly class RequestRepayment
{
    public function __construct(private RepaymentChoices $choices, private AdvanceNotifier $notifier) {}

    /**
     * @param  Money|null  $amount  For a part repayment only.
     * @param  RepaymentKind|null  $tenure  Keep or shorten, for part of a payroll advance.
     *
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     * @throws RepaymentRefused
     */
    public function handle(Advance $advance, User $borrower, RepaymentRequestType $type, ?Money $amount, ?RepaymentKind $tenure): RepaymentRequest
    {
        OfferOwner::assert($advance, $borrower);

        return DB::transaction(function () use ($advance, $borrower, $type, $amount, $tenure): RepaymentRequest {
            $locked = Advance::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($advance->id);

            if (! in_array($locked->status, [AdvanceStatus::Active, AdvanceStatus::Overdue], true)) {
                throw new AdvanceTransitionRefused("Nothing can be repaid in {$locked->status->value}.");
            }

            $choice = $this->choices->choose($locked, $type, $amount, $tenure, LusakaTime::today());
            $ngwee = AdvanceQuoter::ngwee($choice->amount);
            $open = RepaymentRequest::openFor($locked->id);

            if ($open !== null) {
                // A double tap is the same choice.
                if ($open->type === $type && $open->tenure_choice === $choice->tenure && $open->amount_ngwee === $ngwee) {
                    return $open;
                }

                $open->status = RepaymentRequestStatus::Replaced;
                $open->save();
            }

            $request = RepaymentRequest::query()->create([
                'advance_id' => $locked->id,
                'requested_by' => $borrower->id,
                'type' => $type,
                'tenure_choice' => $choice->tenure,
                'amount_ngwee' => $ngwee,
            ]);
            $this->notifier->repaymentRequested($locked);

            return $request;
        });
    }
}
