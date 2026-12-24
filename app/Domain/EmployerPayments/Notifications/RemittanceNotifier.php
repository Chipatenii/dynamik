<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Notifications;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Support\LusakaTime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Emails about what employers pay Dynamik (SYSTEM_DESIGN.md section 6.7). Company name and
 * payday only, no amounts. Everything is queued after the database change is saved.
 */
final class RemittanceNotifier
{
    // Accounts check the proof and record the money.
    public function proofUploaded(DeductionSchedule $schedule): void
    {
        $employer = Employer::query()->findOrFail($schedule->employer_id);
        $this->staff([StaffPermission::RecordRepayments], $employer, 'proof', $schedule);
    }

    /**
     * @param  string  $event  late, final, unanswered or hold.
     */
    public function overdue(DeductionSchedule $schedule, string $event, Employer $employer): void
    {
        $this->staff([StaffPermission::RecordRepayments, StaffPermission::ApproveEmployers], $employer, $event, $schedule);
        $this->employer($employer, $event, $schedule);
    }

    public function holdLifted(Employer $employer): void
    {
        $this->employer($employer, 'lifted', null);
    }

    /**
     * @param  list<StaffPermission>  $permissions
     */
    private function staff(array $permissions, Employer $employer, string $event, DeductionSchedule $schedule): void
    {
        $users = User::query()
            ->where('type', UserType::Staff->value)
            ->where('is_active', true)
            ->permission(array_map(static fn (StaffPermission $permission): string => $permission->value, $permissions))
            ->get();

        $this->send($users, 'admin', $employer, $event, $schedule);
    }

    private function employer(Employer $employer, string $event, ?DeductionSchedule $schedule): void
    {
        $users = User::query()
            ->where('type', UserType::Employer->value)
            ->where('is_active', true)
            ->whereIn('id', EmployerUser::query()->where('employer_id', $employer->id)->select('user_id'))
            ->get();

        $this->send($users, 'employer', $employer, $event, $schedule);
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function send(Collection $users, string $audience, Employer $employer, string $event, ?DeductionSchedule $schedule): void
    {
        $payday = $schedule === null ? '' : LusakaTime::formatForText($schedule->payday);
        $holdOn = $schedule === null ? '' : LusakaTime::formatForText($schedule->payday->addDays($employer->hold_after_days));

        foreach ($users as $user) {
            if ($user->email === null) {
                continue;
            }

            // A CEO or COO may not open deduction lists, but always opens the holds page.
            $link = match (true) {
                $audience === 'employer' => route('employer.deductions.index'),
                $event !== 'hold' && $schedule !== null && $user->can(StaffPermission::ViewAdvances->value) => route('admin.deductions.show', $schedule->id),
                default => route('admin.employer-holds.index'),
            };

            Mail::to($user->email)->queue((new RemittanceMail($audience, $event, $employer->name, $payday, $holdOn, $link))->afterCommit());
        }
    }
}
