<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\BackupFailedAlert;
use App\Support\Backup\BackupFailed;
use App\Support\Backup\BackupRunner;
use App\Support\Backup\LastBackup;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Nightly at 02:30 and before every deploy (SYSTEM_DESIGN.md sections 7 and 9). A command
 * rather than a queued job, because the queue workers stop a job after 60 seconds.
 */
final class BackupDatabase extends Command
{
    protected $signature = 'app:backup {--check-restore : Also restore the copy into a separate database and compare it}';

    protected $description = 'Make an encrypted backup of the database, private documents and settings';

    public function handle(BackupRunner $backup): int
    {
        if (! Config::boolean('backup.enabled')) {
            $this->warn('Backups are switched off (BACKUP_ENABLED), so no backup was made.');

            return self::SUCCESS;
        }

        try {
            $folder = $backup->run((bool) $this->option('check-restore'));
        } catch (BackupFailed $e) {
            return $this->reportFailure($e);
        }

        $this->info("Backup finished: {$folder}");

        return self::SUCCESS;
    }

    private function reportFailure(BackupFailed $failure): int
    {
        Log::error('The backup failed.', ['step' => $failure->step->value, 'reason' => $failure->reason->value, 'detail' => $failure->detail]);
        $this->error($failure->step->alert());
        $this->line($failure->reason->alert());
        $this->line("Detail: {$failure->detail}");

        $address = Config::get('monitoring.alert_email');

        if (! is_string($address) || $address === '') {
            $this->error('ALERT_EMAIL is not set, so no alert was emailed.');

            return self::FAILURE;
        }

        try {
            Mail::to($address)->send(new BackupFailedAlert($failure->step, $failure->reason, $failure->detail, $this->lastBackup()));
        } catch (Throwable $e) {
            Log::error('The backup alert could not be emailed.', ['reason' => $e::class]);
            $this->error('The alert could not be emailed.');
        }

        return self::FAILURE;
    }

    /**
     * The date is kept in the database, which may be the very thing that is down. The alert
     * must still go out then.
     */
    private function lastBackup(): string
    {
        try {
            $finished = LastBackup::finishedAt();
        } catch (Throwable) {
            return Text::get('monitoring.backup_last_unknown');
        }

        return $finished === null
            ? Text::get('monitoring.backup_none')
            : Text::get('monitoring.backup_last', ['date' => LusakaTime::formatForText($finished)]);
    }
}
