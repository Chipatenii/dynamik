<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

/**
 * The borrower account lifecycle (SYSTEM_DESIGN.md section 6.1, approved by the client on
 * 25 November 2026). Only an Active account can apply. Every allowed move is listed here,
 * and any other is refused.
 */
enum AccountStatus: string
{
    case PendingEmployer = 'pending_employer';
    case PendingLender = 'pending_lender';
    case Active = 'active';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    // No longer works for the employer. Cannot borrow, but can still repay (PHASES.md P2-17).
    case Left = 'left';

    public function canMoveTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::PendingEmployer => [self::PendingLender, self::Rejected],
            self::PendingLender => [self::Active, self::Rejected],
            self::Active => [self::Suspended, self::Left],
            self::Suspended => [self::Active],
            // An admin undoes a mistake (Innocent, 24 December 2026).
            self::Left => [self::Active],
            self::Rejected => [],
        }, true);
    }
}
