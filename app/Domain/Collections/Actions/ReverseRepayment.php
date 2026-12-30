<?php

declare(strict_types=1);

namespace App\Domain\Collections\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Collections\Enums\RepaymentChannel;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Collections\Notifications\RepaymentSms;
use App\Domain\Collections\Support\AdvanceAccount;
use App\Domain\Collections\Support\ScheduleRestart;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\BorrowerMessage;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Support\Ledger;
use App\Support\LusakaTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Accounts correct a repayment recorded by mistake (PHASES.md P2-10). Its ledger entries are
 * reversed, never edited (CLAUDE.md section 5, rule 1). If it had settled the advance, the
 * advance is open again, and late days since then are charged.
 */
final readonly class ReverseRepayment
{
    public function __construct(private AdvanceAccount $account, private MarkAdvanceOverdue $markOverdue, private ScheduleRestart $schedule) {}

    /**
     * @param  bool  $correctsDeduction  Only CorrectDeduction, which also changes what the employer owes.
     *
     * @throws AuthorizationException
     * @throws RepaymentRefused
     */
    public function handle(Repayment $repayment, User $accountsUser, string $reason, bool $correctsDeduction = false): Repayment
    {
        if (! $accountsUser->can(StaffPermission::RecordRepayments->value)) {
            throw new AuthorizationException('Only Accounts can reverse a repayment.');
        }

        if ($repayment->channel === RepaymentChannel::EmployerDeduction && ! $correctsDeduction) {
            throw new RepaymentRefused('repayment_is_deduction');
        }

        $reversed = DB::transaction(function () use ($repayment, $accountsUser, $reason): Repayment {
            $advance = Advance::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($repayment->advance_id);
            $locked = Repayment::query()->with('ledgerEntry')->lockForUpdate()->findOrFail($repayment->id);

            if ($locked->reversed_at !== null) {
                throw new RepaymentRefused('repayment_already_reversed');
            }

            // Later payments were shared out after this one, so they go first.
            if (Repayment::live($advance->id)->max('id') !== $locked->id) {
                throw new RepaymentRefused('repayment_not_latest');
            }

            $today = LusakaTime::today();
            Ledger::reverse($locked->ledgerEntry, $today, $accountsUser->id);

            $others = array_filter([$locked->adjustment_entry_id, $locked->fee_entry_id, $locked->service_fee_entry_id, $locked->interest_entry_id]);

            foreach (LedgerEntry::query()->whereIn('id', $others)->orderBy('id')->get() as $entry) {
                Ledger::reverse($entry, $today, $accountsUser->id);
            }

            if ($locked->kind !== RepaymentKind::Standard) {
                $this->schedule->restore($advance, $locked);
            }

            $locked->reversed_by = $accountsUser->id;
            $locked->reversed_at = now()->toImmutable();
            $locked->reversal_reason = $reason;
            $locked->save();

            if ($advance->status === AdvanceStatus::Repaid) {
                $advance = AdvanceTransitions::move($advance, AdvanceStatus::Active, $accountsUser->id, $reason, static function (): void {});
            } else {
                AdvanceEvent::query()->create([
                    'advance_id' => $advance->id,
                    'from_status' => $advance->status,
                    'to_status' => $advance->status,
                    'actor_id' => $accountsUser->id,
                    'reason' => $reason,
                ]);
            }

            $this->account->updateInstalments($advance);
            $this->markOverdue->handle($advance);

            return $locked;
        });

        BorrowerMessage::send($reversed->borrower_id, new RepaymentSms($reversed->id, 'reversed'));

        return $reversed;
    }
}
