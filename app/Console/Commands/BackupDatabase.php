<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\BackupFailedAlert;
use App\Support\Backup\BackupFailed;
use App\Support\Backup\BackupRunner;
use App\Support\Backup\BackupStep;
use App\Support\Backup\LastBackup;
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
            return $this->reportFailure($e->step, $e->reason);
        } catch (Throwable $e) {
            // The message of a database error can quote rows, so only its kind is kept.
            return $this->reportFailure(BackupStep::Finish, $e::class);
        }

        $this->info("Backup finished: {$folder}");

        return self::SUCCESS;
    }

    private function reportFailure(BackupStep $step, string $reason): int
    {
        Log::error('The backup failed.', ['step' => $step->value, 'reason' => $reason]);
        $this->error("Backup failed at {$step->value}: {$reason}.");

        $address = Config::get('monitoring.alert_email');

        if (! is_string($address) || $address === '') {
            $this->error('ALERT_EMAIL is not set, so no alert was emailed.');

            return self::FAILURE;
        }

        try {
            Mail::to($address)->send(new BackupFailedAlert($step, LastBackup::finishedAt()));
        } catch (Throwable $e) {
            Log::error('The backup alert could not be emailed.', ['reason' => $e::class]);
            $this->error('The alert could not be emailed.');
        }

        return self::FAILURE;
    }
}
