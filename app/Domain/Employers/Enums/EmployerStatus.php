<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

// Only active employers appear at registration.
enum EmployerStatus: string
{
    case Active = 'active';
    // Set by ChaseRemittance and ended by LiftEmployerHold, never typed in (PHASES.md P2-E5).
    case OnHold = 'on_hold';
    case Inactive = 'inactive';
}
