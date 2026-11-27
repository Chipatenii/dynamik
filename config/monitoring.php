<?php

declare(strict_types=1);

// Monitoring (SYSTEM_DESIGN.md section 9, PHASES.md P1-12). Innocent confirmed on
// 26 November 2026 that alerts go by email to an address in the server's .env.

return [

    // Where alerts are emailed. Required in production (php artisan app:check-env).
    'alert_email' => env('ALERT_EMAIL'),

    // SYSTEM_DESIGN.md section 9: alert at 80% disk usage.
    'disk_alert_percent' => 80,

    // A disk alert is repeated at most once a day while the disk stays full.
    'disk_alert_repeat_hours' => 24,

    // /health reports the scheduler or a queue as stopped when its heartbeat is older than
    // this. Heartbeats are written every minute. Operational setting, not a business rule.
    'heartbeat_stale_minutes' => 5,

    // The queues the workers run (SYSTEM_DESIGN.md section 9): OTP codes on high, the rest
    // on default.
    'queues' => ['high', 'default'],

];
