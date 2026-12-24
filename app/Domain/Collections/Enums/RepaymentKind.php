<?php

declare(strict_types=1);

namespace App\Domain\Collections\Enums;

/**
 * What a repayment does to the schedule (SYSTEM_DESIGN.md sections 5.9 to 5.11).
 */
enum RepaymentKind: string
{
    // Clears what is owed. The schedule stays as it is, unless it settles the advance.
    case Standard = 'standard';
    // Pays the charges and a new application fee, and moves the due date one month.
    case InterestOnly = 'interest_only';
    // Repays part of a direct advance before its due date, so the charges for the days left go
    // down. RecordRepayment works this out from an ordinary repayment. Nobody chooses it.
    case PartDirect = 'part_direct';
    // Repays part of a payroll advance early: same paydays, lower instalments.
    case KeepTenure = 'keep_tenure';
    // The same, over fewer paydays.
    case ShortenTenure = 'shorten_tenure';

    public function isEarlyPart(): bool
    {
        return $this === self::KeepTenure || $this === self::ShortenTenure;
    }

    /**
     * @return list<string>
     */
    public static function earlyPart(): array
    {
        return [self::KeepTenure->value, self::ShortenTenure->value];
    }
}
