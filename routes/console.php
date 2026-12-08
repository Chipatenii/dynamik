<?php

declare(strict_types=1);

use App\Domain\Collections\Jobs\BuildDeductionSchedules;
use App\Domain\Offers\Jobs\ExpireOffers;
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

// SYSTEM_DESIGN.md section 7. Lusaka time. They only find the work and queue it.
Schedule::job(new ExpireOffers)->everyFifteenMinutes()->name('ExpireOffers')->withoutOverlapping();
Schedule::job(new BuildDeductionSchedules)->dailyAt('00:30')->timezone('Africa/Lusaka')->name('BuildDeductionSchedules')->withoutOverlapping();
