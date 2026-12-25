<?php

declare(strict_types=1);

namespace App\Domain\Collections\Actions;

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Notifications\ReminderSms;
use App\Domain\Identity\Notifications\EmailCopy;
use App\Domain\Notifications\Jobs\SendEmail;
use App\Domain\Notifications\Jobs\SendSms;
use App\Support\LusakaTime;
use Illuminate\Support\Facades\DB;

/**
 * Queues today's reminder for one repayment, by SMS and email (PHASES.md P2-13). Safe to run
 * again, as each repayment is reminded at most once a day.
 */
final class RemindBorrower
{
    public function handle(Instalment $instalment): void
    {
        DB::transaction(static function () use ($instalment): void {
            $locked = Instalment::query()->lockForUpdate()->findOrFail($instalment->id);
            $today = LusakaTime::today();

            if ($locked->status !== InstalmentStatus::Due || $locked->last_reminded_on?->toDateString() === $today->toDateString()) {
                return;
            }

            $locked->last_reminded_on = $today;
            $locked->save();

            $advance = Advance::query()->withoutGlobalScopes()->with('borrower:id,user_id')->findOrFail($locked->advance_id);
            $sms = new ReminderSms($locked->id);
            SendSms::dispatch($sms)->afterCommit();
            SendEmail::dispatch(new EmailCopy($sms, $advance->borrower->user_id, 'reminder'))->afterCommit();
        });
    }
}
