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

    public function canMoveTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::PendingEmployer => [self::PendingLender, self::Rejected],
            self::PendingLender => [self::Active, self::Rejected],
            self::Active => [self::Suspended],
            self::Suspended => [self::Active],
            self::Rejected => [],
        }, true);
    }
}
