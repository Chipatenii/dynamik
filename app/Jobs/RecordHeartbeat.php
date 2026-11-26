<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\Monitoring\Heartbeat;
use Illuminate\Support\Facades\Config;

/**
 * Runs every minute in the scheduler itself (SYSTEM_DESIGN.md section 7): records that
 * the scheduler is alive and sends a heartbeat through each queue.
 */
final class RecordHeartbeat
{
    public function __invoke(): void
    {
        Heartbeat::record('scheduler');

        foreach (Config::array('monitoring.queues') as $queue) {
            if (is_string($queue)) {
                QueueHeartbeat::dispatch($queue);
            }
        }
    }
}
