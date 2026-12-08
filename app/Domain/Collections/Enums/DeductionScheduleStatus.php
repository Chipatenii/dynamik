<?php

declare(strict_types=1);

namespace App\Domain\Collections\Enums;

/**
 * A deduction list's state. Sending it to the employer is PHASES.md P2-11.
 */
enum DeductionScheduleStatus: string
{
    case Built = 'built';
}
