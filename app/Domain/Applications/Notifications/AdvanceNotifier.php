<?php

declare(strict_types=1);

namespace App\Domain\Applications\Notifications;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\EmailCopy;
use App\Domain\Notifications\Jobs\SendEmail;
use App\Domain\Notifications\Jobs\SendSms;
use App\Domain\Payouts\Models\Payout;
use App\Domain\Payouts\Models\PayoutAccount;
use Illuminate\Support\Facades\Mail;

/**
 * Tells everyone SYSTEM_DESIGN.md section 6.2 lists when an advance moves. Dynamik staff
 * are every active staff member who can view advances, by email; the borrower by SMS; the
 * employer's portal users by email. Everything is queued after the database change is saved.
 */
final class AdvanceNotifier
{
    /**
     * @param  string  $rules  The failed rules, named, when the advance goes to a loan officer.
     */
    public function moved(Advance $advance, AdvanceStatus $to, string $rules = ''): void
    {
        switch ($to) {
            case AdvanceStatus::EmployerReview:
                $this->employerUsers($advance, 'applied');
                $this->staff($advance, 'applied');
                break;
            case AdvanceStatus::AutoCheck:
                $this->staff($advance, 'employer_approved');
                break;
            case AdvanceStatus::OfficerReview:
                $this->staff($advance, 'officer_review', $rules);
                break;
            case AdvanceStatus::Offered:
                $this->borrower($advance, 'offer');
                $this->staff($advance, 'offered');
                break;
            case AdvanceStatus::Accepted:
                $this->staff($advance, 'accepted');
                break;
            case AdvanceStatus::Withdrawn:
                $this->staff($advance, 'withdrawn');
                $this->employerUsers($advance, 'withdrawn');
                break;
            case AdvanceStatus::Expired:
                $this->borrower($advance, 'expired');
                $this->staff($advance, 'expired');
                break;
            case AdvanceStatus::Declined:
                $this->borrower($advance, 'declined');
                $this->staff($advance, 'declined');
                break;
            case AdvanceStatus::PayingOut:
                $this->staff($advance, 'paying_out');
                break;
            case AdvanceStatus::PayoutFailed:
                $this->borrower($advance, 'payout_failed');
                $this->staff($advance, 'payout_failed');
                break;
            case AdvanceStatus::Overdue:
                $this->borrower($advance, 'overdue');
                $this->staff($advance, 'overdue');
                break;
            case AdvanceStatus::Repaid:
                // The borrower is told with the repayment itself (RepaymentSms).
                $this->staff($advance, 'repaid');
                break;
            default:
                break;
        }
    }

    /**
     * The payout is confirmed. When a later payout changed the figures, the borrower is sent
     * the new amounts (CLAUDE.md section 7, late payout).
     */
    public function paid(Advance $advance, bool $figuresChanged): void
    {
        $this->borrower($advance, $figuresChanged ? 'paid_updated' : 'paid');
        $this->employerUsers($advance, 'paid');
        $this->staff($advance, 'paid');
    }

    /**
     * Several interest-only payments in a row, for staff to review. The borrower is not
     * blocked (SYSTEM_DESIGN.md section 5.9).
     */
    public function interestOnlyRepeated(Advance $advance): void
    {
        $this->staff($advance, 'interest_only_repeated');
    }

    /**
     * The employer did not deduct a repayment, so the borrower is late (SYSTEM_DESIGN.md
     * section 6.7). The borrower gets DeductionMissedSms.
     */
    public function deductionMissed(Advance $advance): void
    {
        $this->staff($advance, 'deduction_missed');
    }

    /**
     * The borrower chose what to repay. Accounts look out for the money (PHASES.md P2-X2).
     */
    public function repaymentRequested(Advance $advance): void
    {
        foreach ($this->staffWith(StaffPermission::RecordRepayments) as $member) {
            if ($member->email !== null) {
                Mail::to($member->email)->queue((new AdvanceUpdateMail($advance, 'admin', 'repayment_requested', route('admin.advances.show', $advance->id)))->afterCommit());
            }
        }
    }

    /**
     * A new mobile money number for Accounts to check (Innocent, 8 December 2026).
     */
    public function payoutAccountAdded(PayoutAccount $account): void
    {
        foreach ($this->staffWith(StaffPermission::RecordPayouts) as $member) {
            if ($member->email !== null) {
                Mail::to($member->email)->queue((new PayoutAccountMail($account))->afterCommit());
            }
        }
    }

    /**
     * A payout waiting in the accounts queue (SYSTEM_DESIGN.md section 6.5).
     */
    public function payoutQueued(Payout $payout): void
    {
        $this->accounts($payout, 'payout_queued');
    }

    /**
     * A payout Accounts have not recorded in time (SYSTEM_DESIGN.md section 7).
     */
    public function payoutLate(Payout $payout): void
    {
        $this->accounts($payout, 'payout_late');
    }

    private function accounts(Payout $payout, string $event): void
    {
        $advance = Advance::query()->withoutGlobalScopes()->findOrFail($payout->advance_id);

        foreach ($this->staffWith(StaffPermission::RecordPayouts) as $member) {
            if ($member->email !== null) {
                Mail::to($member->email)->queue((new AdvanceUpdateMail($advance, 'admin', $event, route('admin.payouts.index')))->afterCommit());
            }
        }
    }

    private function borrower(Advance $advance, string $template): void
    {
        $sms = new AdvanceSms($advance->id, $template);
        SendSms::dispatch($sms)->afterCommit();

        // Approval and payout go by email as well (PHASES.md P2-13).
        $subject = match ($template) {
            'offer' => 'offer',
            'paid', 'paid_updated' => 'paid',
            default => null,
        };

        if ($subject !== null) {
            $userId = Borrower::query()->withoutGlobalScopes()->whereKey($advance->borrower_id)->value('user_id');
            SendEmail::dispatch(new EmailCopy($sms, (int) $userId, $subject))->afterCommit();
        }
    }

    private function staff(Advance $advance, string $event, string $rules = ''): void
    {
        foreach ($this->staffWith(StaffPermission::ViewAdvances) as $member) {
            if ($member->email !== null) {
                Mail::to($member->email)->queue((new AdvanceUpdateMail($advance, 'admin', $event, route('admin.advances.show', $advance->id), $rules))->afterCommit());
            }
        }
    }

    private function employerUsers(Advance $advance, string $event): void
    {
        $users = User::query()
            ->where('type', UserType::Employer->value)
            ->where('is_active', true)
            ->whereIn('id', EmployerUser::query()->where('employer_id', $advance->employer_id)->select('user_id'))
            ->get();

        foreach ($users as $user) {
            if ($user->email !== null) {
                Mail::to($user->email)->queue((new AdvanceUpdateMail($advance, 'employer', $event, $event === 'applied' ? route('employer.advances.show', $advance->id) : route('employer.home')))->afterCommit());
            }
        }
    }

    /**
     * @return iterable<User>
     */
    private function staffWith(StaffPermission $permission): iterable
    {
        return User::query()
            ->where('type', UserType::Staff->value)
            ->where('is_active', true)
            ->permission($permission->value)
            ->get();
    }
}
