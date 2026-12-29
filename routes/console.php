<?php

declare(strict_types=1);

use App\Domain\Applications\Jobs\DeleteUnsentDocuments;
use App\Domain\Collections\Jobs\BuildDeductionSchedules;
use App\Domain\Collections\Jobs\MarkOverdueAdvances;
use App\Domain\Collections\Jobs\SendRepaymentReminders;
use App\Domain\EmployerPayments\Jobs\CheckEmployerRemittances;
use App\Domain\Offers\Jobs\ExpireOffers;
use App\Domain\Payouts\Jobs\FlagDisbursementSla;
use App\Jobs\RecordHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// SYSTEM_DESIGN.md section 7. All times are Africa/Lusaka.
Schedule::call(new RecordHeartbeat)->everyMinute()->name('RecordHeartbeat')->withoutOverlapping();
Schedule::command('app:check-disk')->hourly()->timezone('Africa/Lusaka')->name('CheckDiskUsage')->withoutOverlapping();

// The Sunday backup is also restored into a separate database and compared. The lock ends
// after three hours, so a night that was cut off never blocks the next one.
Schedule::command('app:backup')->days([1, 2, 3, 4, 5, 6])->at('02:30')->timezone('Africa/Lusaka')->name('BackupDatabase')->withoutOverlapping(180)->runInBackground();
Schedule::command('app:backup --check-restore')->weeklyOn(0, '02:30')->timezone('Africa/Lusaka')->name('BackupDatabaseWithRestoreCheck')->withoutOverlapping(180)->runInBackground();

// SYSTEM_DESIGN.md section 7. Lusaka time. They only find the work and queue it.
Schedule::job(new ExpireOffers)->everyFifteenMinutes()->name('ExpireOffers')->withoutOverlapping();
Schedule::job(new DeleteUnsentDocuments)->hourly()->name('DeleteUnsentDocuments')->withoutOverlapping();
Schedule::job(new MarkOverdueAdvances)->dailyAt('00:15')->timezone('Africa/Lusaka')->name('MarkOverdueAdvances')->withoutOverlapping();
Schedule::command('app:reconcile-ledger')->dailyAt('02:00')->timezone('Africa/Lusaka')->name('ReconcileLedger')->withoutOverlapping();
Schedule::job(new BuildDeductionSchedules)->dailyAt('00:30')->timezone('Africa/Lusaka')->name('BuildDeductionSchedules')->withoutOverlapping();
Schedule::job(new SendRepaymentReminders)->dailyAt('08:00')->timezone('Africa/Lusaka')->name('SendRepaymentReminders')->withoutOverlapping();
Schedule::job(new FlagDisbursementSla)->hourly()->timezone('Africa/Lusaka')->name('FlagDisbursementSla')->withoutOverlapping();
Schedule::job(new CheckEmployerRemittances)->dailyAt('07:00')->timezone('Africa/Lusaka')->name('CheckEmployerRemittances')->withoutOverlapping();
