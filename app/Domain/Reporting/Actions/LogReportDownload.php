<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Actions;

use App\Domain\Identity\Models\User;
use App\Domain\Reporting\Data\Report;

/**
 * Keeps who took which report out of the system (PHASES.md P2-14). Never what was in it.
 */
final class LogReportDownload
{
    public function handle(Report $report, User $staff, string $format): void
    {
        $filters = $report->filters;

        activity()->causedBy($staff)->event('report_downloaded')->withProperties(['attributes' => [
            'report' => $filters->type->value,
            'format' => $format,
            'from' => $filters->from?->toDateString(),
            'to' => $filters->to?->toDateString(),
            'employer_id' => $filters->employerId,
            'rows' => $report->count,
        ]])->log('report_downloaded');
    }
}
