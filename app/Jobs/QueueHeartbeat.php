<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\Monitoring\Heartbeat;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Proves a queue's workers are running: a worker has to pick this up for the heartbeat
 * to be recorded. Holds only the queue's name.
 */
final class QueueHeartbeat implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $queueName)
    {
        $this->onQueue($queueName);
    }

    public function handle(): void
    {
        Heartbeat::record('queue:'.$this->queueName);
    }
}
