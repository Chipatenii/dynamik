<?php

declare(strict_types=1);

namespace App\Domain\Collections\Support;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentRequestStatus;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Collections\Models\RepaymentRequest;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Writes an ordinary repayment: its ledger entries, what it cleared, the instalments and the
 * advance's status (SYSTEM_DESIGN.md section 5.11). Used for money Accounts record and for
 * deductions an employer confirms. The caller has checked it is allowed and holds the
 * advance's lock.
 */
final readonly class RepaymentPosting
{
    public function __construct(private AdvanceAccount $account, private LoanCalculator $calculator) {}

    /**
     * @param  CarbonImmutable  $on  The day the position is worked out on.
     * @return array{Repayment, Advance}
     */
    public function post(Advance $locked, int $userId, Money $amount, RepaymentChannel $channel, string $reference, CarbonImmutable $receivedOn, CarbonImmutable $on): array
    {
        $owed = $this->account->owed($locked, $on);
        $settles = $amount->isEqualTo($owed->total());
        $split = $this->calculator->allocate($amount, $owed);
        $entry = Ledger::post($locked->id, LedgerEntryType::RepaymentReceived, $amount->negated(), $receivedOn, $userId);
        $adjustment = null;

        if ($settles) {
            $unused = $this->account->scheduledCharges($locked)->minus($this->account->accrued($locked, $on));

            if (! $unused->isZero()) {
                $adjustment = Ledger::post($locked->id, LedgerEntryType::SettlementAdjustment, $unused->negated(), $on, $userId);
            }

            // The money was here, so penalties added after that day come off.
            $this->reversePenaltiesAfter($locked, $on, $userId);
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
            'recorded_by' => $userId,
        ]);

        $this->closeRequest($repayment);

        $note = Text::get($channel === RepaymentChannel::EmployerDeduction ? 'admin.event_deduction' : 'admin.event_repayment', ['amount' => MoneyFormatter::format($amount), 'date' => LusakaTime::formatForText($receivedOn)]);

        if ($settles) {
            $locked = AdvanceTransitions::move($locked, AdvanceStatus::Repaid, $userId, $note, static function (): void {});
            $this->account->assertCleared($locked);
            $this->account->updateInstalments($locked);

            return [$repayment, $locked];
        }

        $this->account->updateInstalments($locked);

        // A payroll borrower who has caught up is no longer late. Direct settlement has
        // one due date, so it is late until it is repaid.
        if ($locked->status === AdvanceStatus::Overdue && $locked->isPayroll() && $this->account->payableWithoutSettling($locked, LusakaTime::today())->isZero()) {
            return [$repayment, AdvanceTransitions::move($locked, AdvanceStatus::Active, $userId, $note, static function (): void {})];
        }

        AdvanceEvent::query()->create([
            'advance_id' => $locked->id,
            'from_status' => $locked->status,
            'to_status' => $locked->status,
            'actor_id' => $userId,
            'reason' => $note,
        ]);

        return [$repayment, $locked];
    }

    public function reversePenaltiesAfter(Advance $advance, CarbonImmutable $on, int $userId): void
    {
        foreach ($this->account->penalties($advance) as $penalty) {
            if ($penalty->effective_date->toDateString() > $on->toDateString()) {
                Ledger::reverse($penalty, LusakaTime::today(), $userId);
            }
        }
    }

    /**
     * What the borrower asked for was worked out before this payment, so it is done with.
     */
    public function closeRequest(Repayment $repayment): void
    {
        $request = RepaymentRequest::openFor($repayment->advance_id);

        if ($request !== null) {
            $request->status = RepaymentRequestStatus::Recorded;
            $request->repayment_id = $repayment->id;
            $request->save();
        }
    }

    /**
     * Everything paid so far counts, so the position is on the day of the latest payment.
     */
    public static function positionDate(Advance $advance, CarbonImmutable $receivedOn): CarbonImmutable
    {
        $latest = Repayment::live($advance->id)->orderByDesc('received_on')->first()?->received_on;

        return $latest !== null && $latest->toDateString() > $receivedOn->toDateString() ? $latest : $receivedOn;
    }
}
