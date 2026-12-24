<?php

declare(strict_types=1);

namespace App\Support\Backup;

use App\Support\Text;

/**
 * The parts of a backup, so an alert can say which one failed without quoting any output.
 */
enum BackupStep: string
{
    case Settings = 'settings';
    case Lock = 'lock';
    case Database = 'database';
    case RestoreCheck = 'restore_check';
    case Documents = 'documents';
    case Keys = 'keys';
    case Finish = 'finish';

    public function alert(): string
    {
        return Text::get('monitoring.backup_failed_'.$this->value);
    }
}
