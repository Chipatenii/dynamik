<?php

declare(strict_types=1);

namespace App\Domain\Collections\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Collections\Notifications\RepaymentSms;
use App\Domain\Collections\Support\AdvanceAccount;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\LoanEngine\LoanCalculator;
use App\Domain\Notifications\Jobs\SendSms;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Accounts record money received from a borrower (PHASES.md P2-10). It counts from the day
 * it was received, clears charges, then penalties, then the amount borrowed (SYSTEM_DESIGN.md
 * section 5.11), and when it covers everything owed that day the advance is Repaid.
 */
final readonly class RecordRepayment
{
    public function __construct(
        private AdvanceAccount $account,
        private LoanCalculator $calculator,
        private AdvanceNotifier $notifier,
        private MarkAdvanceOverdue $markOverdue,
    ) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     * @throws RepaymentRefused
     */
    public function handle(Advance $advance, User $accountsUser, Money $amount, RepaymentChannel $channel, string $reference, CarbonImmutable $receivedOn): Repayment
    {
        if (! $accountsUser->can(StaffPermission::RecordRepayments->value)) {
            throw new AuthorizationException('Only Accounts can record a repayment.');
        }

        // The same reference typed with other spacing or capitals is the same payment.
        $reference = mb_strtoupper((string) preg_replace('/\s+/', '', $reference));
        $receivedOn = $receivedOn->setTimezone(LusakaTime::TIMEZONE)->startOfDay();

        if (! $amount->isPositive()) {
            throw new RepaymentRefused('repayment_amount_positive');
        }

        if ($receivedOn->greaterThan(LusakaTime::today())) {
            throw new RepaymentRefused('repayment_date_future');
        }

        [$repayment, $moved] = DB::transaction(function () use ($advance, $accountsUser, $amount, $channel, $reference, $receivedOn): array {
            $locked = Advance::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($advance->id);

            // Two people recording one payment on different advances wait for each other here.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["repayment:{$channel->value}:{$reference}"]);

            // Before the status, so sending a settling payment twice says what happened.
            if (Repayment::query()->whereNull('reversed_at')->where('channel', $channel->value)->where('external_reference', $reference)->exists()) {
                throw new RepaymentRefused('repayment_reference_used');
            }

            // If the nightly job has not run, late days are added now, so nothing is settled short.
            $locked = $this->markOverdue->handle($locked);

            if (! in_array($locked->status, [AdvanceStatus::Active, AdvanceStatus::Overdue], true)) {
                throw new AdvanceTransitionRefused("A repayment cannot be recorded in {$locked->status->value}.");
            }

            if ($locked->payout_date === null || $receivedOn->toDateString() < $locked->payout_date->toDateString()) {
                throw new RepaymentRefused('repayment_date_before_payout');
            }

            // Everything paid so far counts, so the position is on the day of the latest payment.
            $latest = Repayment::live($locked->id)->orderByDesc('received_on')->first()?->received_on;
            $on = $latest !== null && $latest->toDateString() > $receivedOn->toDateString() ? $latest : $receivedOn;

            $owed = $this->account->owed($locked, $on);
            $settles = $amount->isEqualTo($owed->total());

            if ($amount->isGreaterThan($owed->total())) {
                throw new RepaymentRefused('repayment_too_much', ['amount' => MoneyFormatter::format($owed->total())]);
            }

            $this->checkEarly($locked, $amount, $on, $settles);

            $split = $this->calculator->allocate($amount, $owed);
            $entry = Ledger::post($locked->id, LedgerEntryType::RepaymentReceived, $amount->negated(), $receivedOn, $accountsUser->id);
            $adjustment = null;

            if ($settles) {
                $unused = $this->calculator->sum(Money::ofMinor((int) $locked->service_fee_ngwee, 'ZMW'), Money::ofMinor((int) $locked->interest_ngwee, 'ZMW'))
                    ->minus($this->account->accrued($locked, $on));

                if (! $unused->isZero()) {
                    $adjustment = Ledger::post($locked->id, LedgerEntryType::SettlementAdjustment, $unused->negated(), $on, $accountsUser->id);
                }

                // The money was here, so penalties added after that day come off.
                foreach ($this->account->penalties($locked) as $penalty) {
                    if ($penalty->effective_date->toDateString() > $on->toDateString()) {
                        Ledger::reverse($penalty, LusakaTime::today(), $accountsUser->id);
                    }
                }
            }

            $repayment = Repayment::query()->create([
                'advance_id' => $locked->id,
                'borrower_id' => $locked->borrower_id,
                'amount_ngwee' => AdvanceQuoter::ngwee($amount),
                'channel' => $channel,
                'external_reference' => $reference,
                'received_on' => $receivedOn->toDateString(),
                'charges_ngwee' => AdvanceQuoter::ngwee($split->charges),
                'penalties_ngwee' => AdvanceQuoter::ngwee($split->penalties),
                'principal_ngwee' => AdvanceQuoter::ngwee($split->principal),
                'ledger_entry_id' => $entry->id,
                'adjustment_entry_id' => $adjustment?->id,
                'recorded_by' => $accountsUser->id,
            ]);

            $note = Text::get('admin.event_repayment', ['amount' => MoneyFormatter::format($amount), 'date' => LusakaTime::formatForText($receivedOn)]);

            if ($settles) {
                $locked = AdvanceTransitions::move($locked, AdvanceStatus::Repaid, $accountsUser->id, $note, static function (): void {});
                $this->account->assertCleared($locked);
                $this->account->updateInstalments($locked);

                return [$repayment, $locked];
            }

            $this->account->updateInstalments($locked);

            // A payroll borrower who has caught up is no longer late. Direct settlement has
            // one due date, so it is late until it is repaid.
            if ($locked->status === AdvanceStatus::Overdue && $locked->isPayroll() && $this->account->payableWithoutSettling($locked, LusakaTime::today())->isZero()) {
                return [$repayment, AdvanceTransitions::move($locked, AdvanceStatus::Active, $accountsUser->id, $note, static function (): void {})];
            }

            AdvanceEvent::query()->create([
                'advance_id' => $locked->id,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'actor_id' => $accountsUser->id,
                'reason' => $note,
            ]);

            return [$repayment, $locked];
        });

        $repaid = $moved->status === AdvanceStatus::Repaid;
        SendSms::dispatch(new RepaymentSms($repayment->id, $repaid ? 'settled' : 'received'))->afterCommit();

        if ($repaid) {
            $this->notifier->moved($moved, AdvanceStatus::Repaid);
        }

        return $repayment;
    }

    /**
     * Payroll advances only: money beyond the instalments already due repays early. In full,
     * it waits while a deduction is being made. In part, it needs a new schedule, which comes
     * with P2-X2.
     *
     * @throws RepaymentRefused
     */
    private function checkEarly(Advance $advance, Money $amount, CarbonImmutable $on, bool $settles): void
    {
        if (! $amount->isGreaterThan($this->account->payableWithoutSettling($advance, $on))) {
            return;
        }

        if ($this->account->closedForEarlyRepayment($advance, LusakaTime::today())) {
            throw new RepaymentRefused('repayment_after_payday');
        }

        if (! $settles) {
            throw new RepaymentRefused('repayment_part_early', ['amount' => MoneyFormatter::format($this->account->owed($advance, $on)->total())]);
        }
    }
}
