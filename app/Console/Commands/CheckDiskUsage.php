<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\DiskSpaceLow;
use App\Support\Monitoring\DiskUsage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Hourly (SYSTEM_DESIGN.md section 7): emails the alert address when the disk is 80%
 * full, at most once a day while it stays that way.
 */
final class CheckDiskUsage extends Command
{
    protected $signature = 'app:check-disk';

    protected $description = 'Email an alert when the server disk is 80% full';

    public function handle(DiskUsage $disk): int
    {
        $percent = $disk->percentUsed(storage_path());

        if ($percent < Config::integer('monitoring.disk_alert_percent')) {
            $this->info("Disk {$percent}% full.");

            return self::SUCCESS;
        }

        Log::warning('Disk usage is high.', ['percent' => $percent]);

        $address = Config::get('monitoring.alert_email');

        if (! is_string($address) || $address === '') {
            $this->error('ALERT_EMAIL is not set, so no alert was emailed.');

            return self::FAILURE;
        }

        // One email per day is enough while the disk stays full.
        if (Cache::add('alert:disk', true, now()->addHours(Config::integer('monitoring.disk_alert_repeat_hours')))) {
            Mail::to($address)->send(new DiskSpaceLow($percent));
        }

        $this->warn("Disk {$percent}% full.");

        return self::SUCCESS;
    }
}
