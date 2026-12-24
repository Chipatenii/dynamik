<?php

declare(strict_types=1);

namespace App\Support\Backup;

use App\Support\Text;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Throwable;

/**
 * Why a backup failed, in words that are safe to email. The output of pg_dump, pg_restore,
 * tar, gpg and PostgreSQL can quote borrower data, so it is only matched against known
 * errors here and never passed on.
 */
enum BackupReason: string
{
    case DiskFull = 'disk_full';
    case DatabaseLogin = 'database_login';
    case DatabaseMissing = 'database_missing';
    case DatabasePermission = 'database_permission';
    case DatabaseVersion = 'database_version';
    case DatabaseUnreachable = 'database_unreachable';
    case KeyUnusable = 'key_unusable';
    case FilePermission = 'file_permission';
    case OutOfMemory = 'out_of_memory';
    case ToolMissing = 'tool_missing';
    case TimedOut = 'timed_out';
    case BackupFolder = 'backup_folder';
    case PublicKeys = 'public_keys';
    case RestoreSettings = 'restore_settings';
    case RestoreDiffers = 'restore_differs';
    case SettingsFileMissing = 'settings_file_missing';
    case StillRunning = 'still_running';
    case Incomplete = 'incomplete';
    case Unknown = 'unknown';

    // The order matters: PostgreSQL starts a wrong-password error with "connection to server".
    private const array KNOWN_ERRORS = [
        '/no space left on device|disk full|disk quota exceeded/i' => self::DiskFull,
        '/authentication failed for user|no password supplied|no pg_hba\.conf entry|role "[^"]*" does not exist/i' => self::DatabaseLogin,
        '/database "[^"]*" does not exist/i' => self::DatabaseMissing,
        '/permission denied for|must be owner of/i' => self::DatabasePermission,
        '/server version mismatch|unsupported version/i' => self::DatabaseVersion,
        '/connection to server|connection refused|could not connect|server closed the connection|terminating connection|the database system is/i' => self::DatabaseUnreachable,
        '/unusable public key|invalid keyring|invalid packet|no public key|no valid openpgp data|key .*expired/i' => self::KeyUnusable,
        '/permission denied|operation not permitted|read-only file system/i' => self::FilePermission,
        '/out of memory|cannot allocate memory/i' => self::OutOfMemory,
        '/command not found/i' => self::ToolMissing,
    ];

    public static function fromTool(string $output, ?int $exitCode): self
    {
        return match (true) {
            $exitCode === 127 => self::ToolMissing,
            // Killed by the server, nearly always because it ran out of memory.
            $exitCode === 137 => self::OutOfMemory,
            default => self::fromText($output),
        };
    }

    public static function fromException(Throwable $e): self
    {
        return match (true) {
            $e instanceof ProcessTimedOutException => self::TimedOut,
            $e instanceof ProcessSignaledException => self::OutOfMemory,
            default => self::fromText($e->getMessage()),
        };
    }

    private static function fromText(string $text): self
    {
        foreach (self::KNOWN_ERRORS as $pattern => $reason) {
            if (preg_match($pattern, $text) === 1) {
                return $reason;
            }
        }

        return self::Unknown;
    }

    public function alert(): string
    {
        return Text::get('monitoring.backup_reason_'.$this->value);
    }
}
