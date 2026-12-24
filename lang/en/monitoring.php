<?php

declare(strict_types=1);

// Alert emails (PHASES.md P1-12). Not in CONTENT.md. Approved by Innocent on 14 December 2026.

return [

    'disk_subject' => 'The Dynamik server disk is filling up',
    'disk_text' => 'The disk on the Dynamik server is :percent% full. Free up space or add more before it runs out.',

    // Backup alerts (P1-01). Approved by Innocent on 24 December 2026.
    'backup_subject' => 'The Dynamik backup failed',
    'backup_last' => 'The last good backup finished on :date.',
    'backup_none' => 'No good backup has finished yet.',
    'backup_last_unknown' => 'The date of the last good backup could not be read.',
    'backup_detail' => 'The technical detail is ":detail".',
    'backup_next' => 'Once the problem is fixed, run the backup again.',
    'backup_failed_settings' => 'The backup on the Dynamik server failed while reading the backup settings.',
    'backup_failed_lock' => 'The backup on the Dynamik server did not start.',
    'backup_failed_database' => 'The backup on the Dynamik server failed while copying the database.',
    'backup_failed_restore_check' => 'The backup on the Dynamik server was saved, but the test restore of the copy failed.',
    'backup_failed_documents' => 'The backup on the Dynamik server failed while copying the private documents.',
    'backup_failed_keys' => 'The backup on the Dynamik server failed while copying the server settings.',
    'backup_failed_finish' => 'The backup on the Dynamik server failed while saving the finished backup.',
    'backup_reason_disk_full' => 'The reason is that the server disk is full. Free up space or add more.',
    'backup_reason_database_login' => 'The reason is that the database refused the username or password. Check the database settings in the .env file.',
    'backup_reason_database_missing' => 'The reason is that a database named in the settings does not exist. Check the database names in the .env file.',
    'backup_reason_database_permission' => 'The reason is that the database user is not allowed to read or change something it needs. Check its permissions.',
    'backup_reason_database_version' => 'The reason is that the backup program and the database are different versions. Install the matching PostgreSQL client.',
    'backup_reason_database_unreachable' => 'The reason is that the database could not be reached or closed the connection. Check that PostgreSQL is running.',
    'backup_reason_key_unusable' => 'The reason is that one of the two backup keys cannot be used. It may be damaged or expired.',
    'backup_reason_file_permission' => 'The reason is that the app is not allowed to read or write a file it needs. Check the folder permissions.',
    'backup_reason_out_of_memory' => 'The reason is that the server stopped the backup, most likely because it ran out of memory.',
    'backup_reason_tool_missing' => 'The reason is that a program the backup needs is not installed on the server.',
    'backup_reason_timed_out' => 'The reason is that this step took too long and was stopped.',
    'backup_reason_backup_folder' => 'The reason is that the backup folder is missing or the app cannot write to it.',
    'backup_reason_public_keys' => 'The reason is that the developer key or the Dynamik key is missing, cannot be read, or both are the same key.',
    'backup_reason_restore_settings' => 'The reason is that the test restore is not set up with its own separate database.',
    'backup_reason_restore_differs' => 'The reason is that the restored copy does not match the database. Older backups are being kept until this is fixed.',
    'backup_reason_settings_file_missing' => 'The reason is that the .env settings file was not found.',
    'backup_reason_still_running' => 'The reason is that the earlier backup has not finished or was cut off. The block clears by itself within three hours.',
    'backup_reason_incomplete' => 'The reason is that a backup file was missing, empty or could not be saved.',
    'backup_reason_unknown' => 'The reason is not one the app recognises. A developer needs to look at the technical detail and the server.',
    // Ledger check (PHASES.md P2-15). Approved by Innocent on 24 December 2026.
    'ledger_subject' => 'The Dynamik ledger check found a problem',
    'ledger_text' => 'The balance of :count advance does not match its records.|The balances of :count advances do not match their records.',
    'ledger_numbers' => 'The advance numbers are :numbers.',
    // PHASES.md P2-E3. Approved by Innocent on 25 December 2026.
    'ledger_employers' => 'The payments recorded for some employers do not match what they owe. The employer numbers are :numbers.',
    'ledger_next' => 'Nothing was changed. A developer needs to look at this before more repayments are recorded on it.',

];
