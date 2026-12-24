<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Backup\LastBackup;
use App\Support\Monitoring\Heartbeat;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * SYSTEM_DESIGN.md section 9: an uptime monitor checks this page and alerts when the
 * site, the database, a queue, the scheduler
 * or the backups stop. It answers with ok or fail for each
 * part, and nothing else.
 */
final class HealthController
{
    public function __invoke(): JsonResponse
    {
        $checks = ['database' => $this->databaseWorks(), 'scheduler' => Heartbeat::isFresh('scheduler')];

        foreach (Config::array('monitoring.queues') as $queue) {
            if (is_string($queue)) {
                $checks['queue_'.$queue] = Heartbeat::isFresh('queue:'.$queue);
            }
        }

        if (Config::boolean('backup.enabled')) {
            $checks['backup'] = LastBackup::isGood();
        }

        $healthy = ! in_array(false, $checks, true);

        return new JsonResponse(
            ['status' => $healthy ? 'ok' : 'fail', 'checks' => array_map(fn (bool $ok): string => $ok ? 'ok' : 'fail', $checks)],
            $healthy ? 200 : 503,
            ['Cache-Control' => 'no-store'],
        );
    }

    private function databaseWorks(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
