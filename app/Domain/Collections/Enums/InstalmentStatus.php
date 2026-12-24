<?php

declare(strict_types=1);

namespace App\Domain\Collections\Enums;

/**
 * An instalment's state (PHASES.md P2-10).
 */
enum InstalmentStatus: string
{
    case Due = 'due';
    case Paid = 'paid';
    // Not paid in full because the advance was settled early for less.
    case Settled = 'settled';
}
