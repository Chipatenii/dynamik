<?php

declare(strict_types=1);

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
