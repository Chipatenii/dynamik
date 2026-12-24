<?php

declare(strict_types=1);

// Encrypted backups (SYSTEM_DESIGN.md section 9, PHASES.md P1-01). Approved by Innocent on
// 24 December 2026.

return [

    // Off by default, so a computer without the key and folders is not affected. Required on
    // the live site (php artisan app:check-env).
    'enabled' => (bool) env('BACKUP_ENABLED', false),

    // Where finished backups are kept, one folder each. On the server: /data/backups/<site>.
    'path' => env('BACKUP_PATH'),

    // The public halves of two keys. They can only lock backups, and either private half opens
    // them: one held by the developer, one by Dynamik, so the company can always recover its
    // data (approved by Innocent on 24 December 2026). Private halves are never on the server.
    'public_keys' => [
        'developer' => env('BACKUP_DEVELOPER_LOCK_FILE'),
        'company' => env('BACKUP_COMPANY_LOCK_FILE'),
    ],

    // Backups older than this are deleted after a new one succeeds.
    'keep_days' => 14,

    // /health fails when the last good backup is older than this.
    'stale_after_hours' => 26,

    // Longest any one step may take, in seconds.
    'step_timeout' => 3600,

    // The weekly restore test uses a separate, empty database with its own user, which has
    // no access to the real one. The name must end in _restore. An empty username means the
    // app's own user, for local development only.
    'restore' => [
        'database' => env('BACKUP_RESTORE_DATABASE'),
        'username' => env('BACKUP_RESTORE_USERNAME'),
        'password' => env('BACKUP_RESTORE_PASSWORD'),
    ],

];
