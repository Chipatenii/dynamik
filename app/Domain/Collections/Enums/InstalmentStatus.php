<?php

declare(strict_types=1);

namespace App\Domain\Collections\Enums;

/**
 * An instalment's state. Payment states come with repayment recording (PHASES.md P2-10).
 */
enum InstalmentStatus: string
{
    case Due = 'due';
}
