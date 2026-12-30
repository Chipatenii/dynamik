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
use App\Domain\Collections\Data\RepaymentPlan;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Collections\Notifications\RepaymentSms;
use App\Domain\Collections\Support\AdvanceAccount;
use App\Domain\Collections\Support\RepaymentPlanner;
use App\Domain\Collections\Support\RepaymentPosting;
use App\Domain\Collections\Support\ScheduleRestart;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\BorrowerMessage;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\LoanEngine\Data\Instalment;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use LogicException;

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
        private RepaymentPlanner $planner,
        private ScheduleRestart $schedule,
        private RepaymentPosting $posting,
    ) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     * @throws RepaymentRefused
     */
    public function handle(Advance $advance, User $accountsUser, Money $amount, RepaymentChannel $channel, string $reference, CarbonImmutable $receivedOn, RepaymentKind $kind = RepaymentKind::Standard): Repayment
    {
        if (! $accountsUser->can(StaffPermission::RecordRepayments->value)) {
            throw new AuthorizationException('Only Accounts can record a repayment.');
        }

        if ($channel === RepaymentChannel::EmployerDeduction) {
            throw new LogicException('A deduction is recorded by ConfirmDeduction, which also adds what the employer owes.');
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

        [$repayment, $moved] = DB::transaction(function () use ($advance, $accountsUser, $amount, $channel, $reference, $receivedOn, $kind): array {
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

            $on = RepaymentPosting::positionDate($locked, $receivedOn);

            $directPart = $kind === RepaymentKind::Standard ? $this->planner->directPart($locked, $amount, $on) : null;
            $kind = $directPart->kind ?? $kind;

            if ($kind !== RepaymentKind::Standard) {
                $restarted = $this->restart($locked, $accountsUser, $amount, $channel, $reference, $receivedOn, $on, $kind, $directPart);

                if ($restarted !== null) {
                    return $restarted;
                }
            }

            $owed = $this->account->owed($locked, $on);
            $settles = $amount->isEqualTo($owed->total());

            if ($amount->isGreaterThan($owed->total())) {
                throw new RepaymentRefused('repayment_too_much', ['amount' => MoneyFormatter::format($owed->total())]);
            }

            $this->checkEarly($locked, $amount, $on, $settles);

            return $this->posting->post($locked, $accountsUser->id, $amount, $channel, $reference, $receivedOn, $on);
        });

        $repaid = $moved->status === AdvanceStatus::Repaid;
        BorrowerMessage::send($repayment->borrower_id, new RepaymentSms($repayment->id, match (true) {
            $repaid => 'settled',
            $repayment->kind === RepaymentKind::InterestOnly => 'interest_only',
            $repayment->kind->isEarlyPart() => 'rescheduled',
            default => 'received',
        }));

        if ($repayment->kind === RepaymentKind::InterestOnly && $this->interestOnlyInARow($moved) >= Config::integer('advances.interest_only_alert_after')) {
            $this->notifier->interestOnlyRepeated($moved);
        }

        if ($repaid) {
            $this->notifier->moved($moved, AdvanceStatus::Repaid);
        }

        return $repayment;
    }

    /**
     * A payment that starts new terms (SYSTEM_DESIGN.md sections 5.9 to 5.11). Nothing is
     * returned when an early part repayment turns out to be the full amount, which then
     * settles the advance as usual.
     *
     * @return array{Repayment, Advance}|null
     *
     * @throws RepaymentRefused
     */
    private function restart(Advance $advance, User $accountsUser, Money $amount, RepaymentChannel $channel, string $reference, CarbonImmutable $receivedOn, CarbonImmutable $on, RepaymentKind $kind, ?RepaymentPlan $directPart): ?array
    {
        if ($kind->isEarlyPart() && $advance->isPayroll() && $amount->isEqualTo($this->account->owed($advance, $on)->total())) {
            return null;
        }

        $plan = $directPart ?? ($kind === RepaymentKind::InterestOnly
            ? $this->planner->interestOnly($advance, $on)
            : $this->planner->earlyPart($advance, $amount, $kind, $on, LusakaTime::today()));

        if (! $amount->isEqualTo($plan->amount)) {
            throw new RepaymentRefused('repayment_interest_only_amount', ['amount' => MoneyFormatter::format($plan->amount)]);
        }

        $before = $this->schedule->snapshot($advance);
        $wasCharged = $this->account->scheduledCharges($advance);
        $user = $accountsUser->id;
        $entry = Ledger::post($advance->id, LedgerEntryType::RepaymentReceived, $amount->negated(), $receivedOn, $user);
        $post = static fn (LedgerEntryType $type, Money $charge, CarbonImmutable $date): ?int => $charge->isZero() ? null : Ledger::post($advance->id, $type, $charge, $date, $user)->id;
        $entries = [];

        if ($kind === RepaymentKind::InterestOnly) {
            $entries = [
                'fee_entry_id' => $post(LedgerEntryType::ApplicationFeeCharged, $plan->fee, $receivedOn),
                // The new month starts on the old due date.
                'service_fee_entry_id' => $post(LedgerEntryType::ServiceFeeCharged, $plan->newCharges->serviceFee, $plan->startOn),
                'interest_entry_id' => $post(LedgerEntryType::InterestCharged, $plan->newCharges->interest, $plan->startOn),
            ];
            $this->posting->reversePenaltiesAfter($advance, $on, $user);
        }

        $this->schedule->apply($advance, $plan);

        if ($kind !== RepaymentKind::InterestOnly) {
            // Charges on money no longer borrowed come off.
            $change = $this->account->scheduledCharges($advance)->minus($wasCharged);

            if ($change->isPositive()) {
                throw new LogicException("A part repayment would raise the charges on advance {$advance->id}.");
            }

            $entries['adjustment_entry_id'] = $post(LedgerEntryType::SettlementAdjustment, $change, $on);
        }

        $repayment = Repayment::query()->create($entries + [
            'advance_id' => $advance->id,
            'borrower_id' => $advance->borrower_id,
            'amount_ngwee' => AdvanceQuoter::ngwee($amount),
            'channel' => $channel,
            'external_reference' => $reference,
            'received_on' => $receivedOn->toDateString(),
            'charges_ngwee' => AdvanceQuoter::ngwee($plan->clears->charges),
            'penalties_ngwee' => AdvanceQuoter::ngwee($plan->clears->penalties),
            'principal_ngwee' => AdvanceQuoter::ngwee($plan->clears->principal),
            'fee_ngwee' => AdvanceQuoter::ngwee($plan->fee),
            'ledger_entry_id' => $entry->id,
            'recorded_by' => $user,
            'kind' => $kind,
            'terms_start_on' => $plan->startOn->toDateString(),
            'terms_principal_ngwee' => AdvanceQuoter::ngwee($plan->carried),
            'terms_instalments' => count($plan->instalments),
            'previous_terms' => $before,
        ]);
        $this->posting->closeRequest($repayment);
        $this->account->updateInstalments($advance);

        // Penalties are on the ledger but never on the schedule. A direct advance has some when
        // money received before its due date is recorded late.
        $penalties = array_values($this->account->penalties($advance)->map(static fn (LedgerEntry $penalty): Money => Money::ofMinor($penalty->amount_ngwee, 'ZMW'))->all());
        $expected = $this->calculator->sum(...$penalties, ...array_map(static fn (Instalment $instalment): Money => $instalment->amount, $plan->instalments))
            ->minus($this->account->paid($advance)->penalties);

        if (! Ledger::balance($advance->id)->isEqualTo($expected)) {
            throw new LogicException("The new schedule for advance {$advance->id} does not match its ledger.");
        }

        $note = Text::get($kind === RepaymentKind::PartDirect ? 'admin.event_repayment' : "admin.event_repayment_{$kind->value}", ['amount' => MoneyFormatter::format($amount), 'date' => LusakaTime::formatForText($receivedOn)]);

        // The due date of a direct advance does not move for a part repayment, so it stays late.
        if ($advance->status === AdvanceStatus::Overdue && $kind !== RepaymentKind::PartDirect) {
            return [$repayment, AdvanceTransitions::move($advance, AdvanceStatus::Active, $user, $note, static function (): void {})];
        }

        AdvanceEvent::query()->create([
            'advance_id' => $advance->id,
            'from_status' => $advance->status,
            'to_status' => $advance->status,
            'actor_id' => $user,
            'reason' => $note,
        ]);

        return [$repayment, $advance];
    }

    private function interestOnlyInARow(Advance $advance): int
    {
        $lastOther = Repayment::live($advance->id)->where('kind', '!=', RepaymentKind::InterestOnly->value)->max('id');

        return Repayment::live($advance->id)->where('id', '>', $lastOther ?? 0)->count();
    }

    /**
     * Payroll advances only: money beyond the instalments already due repays early. In full,
     * it waits while a deduction is being made. In part, it needs a new schedule, so
     * Accounts say whether the tenure is kept or shortened.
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

        if ($advance->isPayroll() && $this->account->waitingForDeduction($advance)) {
            throw new RepaymentRefused('repayment_deduction_waiting');
        }

        if (! $settles) {
            throw new RepaymentRefused('repayment_part_early', ['amount' => MoneyFormatter::format($this->account->owed($advance, $on)->total())]);
        }
    }
}
