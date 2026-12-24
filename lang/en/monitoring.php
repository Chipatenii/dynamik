<?php

declare(strict_types=1);

// Alert emails (PHASES.md P1-12). Not in CONTENT.md. Approved by Innocent on 14 December 2026.

return [

    'disk_subject' => 'The Dynamik server disk is filling up',
    'disk_text' => 'The disk on the Dynamik server is :percent% full. Free up space or add more before it runs out.',

    // Backup alerts (P1-01). Awaiting Innocent's approval.
    'backup_subject' => 'The Dynamik backup failed',
    'backup_last' => 'The last good backup finished on :date.',
    'backup_none' => 'No good backup has finished yet.',
    'backup_next' => 'The reason is in the app log on the server. Fix it, then run the backup again.',
    'backup_failed_settings' => 'The backup on the Dynamik server failed while reading the backup settings.',
    'backup_failed_lock' => 'The backup on the Dynamik server did not start because another backup was still running.',
    'backup_failed_database' => 'The backup on the Dynamik server failed while copying the database.',
    'backup_failed_restore_check' => 'The backup on the Dynamik server was saved, but the test restore of the copy failed.',
    'backup_failed_documents' => 'The backup on the Dynamik server failed while copying the private documents.',
    'backup_failed_keys' => 'The backup on the Dynamik server failed while copying the server settings.',
    'backup_failed_finish' => 'The backup on the Dynamik server failed while saving the finished backup.',

];
