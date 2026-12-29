<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Jobs\SendEmail;
use App\Domain\Notifications\Jobs\SendSms;
use Illuminate\Support\Facades\Mail;

/**
 * Tells everyone SYSTEM_DESIGN.md section 6.1 lists when an account moves. Staff are told
 * by email (Innocent, 2 December 2026): every active staff member who can review KYC.
 * Borrowers are told by SMS and by email (Innocent, 29 December 2026). Everything is queued
 * after the database change is saved.
 */
final class AccountNotifier
{
    public function registered(Borrower $borrower): void
    {
        $this->employerUsers($borrower, 'registered', withSms: true);
        $this->staff($borrower, 'registered');
    }

    public function moved(Borrower $borrower, AccountStatus $to, bool $byEmployer = false): void
    {
        switch ($to) {
            case AccountStatus::PendingLender:
                $this->staff($borrower, 'employer_confirmed');
                $this->borrower($borrower, $to);
                break;
            case AccountStatus::Active:
                $this->borrower($borrower, $to);
                $this->employerUsers($borrower, 'activated', withSms: false);
                break;
            case AccountStatus::Rejected:
                $this->borrower($borrower, $to);
                $this->staff($borrower, $byEmployer ? 'employer_rejected' : 'lender_rejected');
                break;
            case AccountStatus::Suspended:
                $this->borrower($borrower, $to);
                break;
            case AccountStatus::Left:
                $this->borrower($borrower, $to);
                $this->staff($borrower, 'left');
                $this->employerUsers($borrower, 'left', withSms: false);
                break;
            case AccountStatus::PendingEmployer:
                break;
        }
    }

    // Two jobs, so a failed SMS never holds back the email.
    private function borrower(Borrower $borrower, AccountStatus $to): void
    {
        SendSms::dispatch(new AccountStatusSms($borrower->user_id, "borrower.sms_account_{$to->value}"))->afterCommit();
        SendEmail::dispatch(new AccountStatusEmail($borrower->user_id, $to))->afterCommit();
    }

    private function employerUsers(Borrower $borrower, string $event, bool $withSms): void
    {
        if ($borrower->employer_id === null) {
            return;
        }

        $users = User::query()
            ->where('type', UserType::Employer->value)
            ->where('is_active', true)
            ->whereIn('id', EmployerUser::query()->where('employer_id', $borrower->employer_id)->select('user_id'))
            ->get();

        foreach ($users as $user) {
            if ($user->email !== null) {
                Mail::to($user->email)->queue((new AccountUpdateMail($borrower, 'employer', $event, route('employer.employees.index')))->afterCommit());
            }

            if ($withSms && $user->phone !== null) {
                SendSms::dispatch(new AccountStatusSms($user->id, 'employer.sms_new_employee'))->afterCommit();
            }
        }
    }

    private function staff(Borrower $borrower, string $event): void
    {
        $officers = User::query()
            ->where('type', UserType::Staff->value)
            ->where('is_active', true)
            ->permission(StaffPermission::ReviewKyc->value)
            ->get();

        foreach ($officers as $officer) {
            if ($officer->email !== null) {
                Mail::to($officer->email)->queue((new AccountUpdateMail($borrower, 'admin', $event, route('admin.kyc.show', $borrower->id)))->afterCommit());
            }
        }
    }
}
