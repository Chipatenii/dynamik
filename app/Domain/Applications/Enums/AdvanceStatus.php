<?php

declare(strict_types=1);

namespace App\Domain\Applications\Enums;

/**
 * The advance states approved on 25 November 2026 (SYSTEM_DESIGN.md section 6.2). This is
 * the one place the allowed moves are listed; any other move is refused (CLAUDE.md
 * section 5, rule 5). There are no extensions (client, 10 and 11 December 2026). PHASES.md P1-C6 wrote the actions from
 * Auto check to Active, and P2-04 the application that starts in Employer review.
 */
enum AdvanceStatus: string
{
    case EmployerReview = 'employer_review';
    case AutoCheck = 'auto_check';
    case OfficerReview = 'officer_review';
    case Offered = 'offered';
    case Accepted = 'accepted';
    case Withdrawn = 'withdrawn';
    case Expired = 'expired';
    case Declined = 'declined';
    case PayingOut = 'paying_out';
    case PayoutFailed = 'payout_failed';
    case Active = 'active';
    case Overdue = 'overdue';
    case Repaid = 'repaid';

    /**
     * @return list<self>
     */
    public function allowedMoves(): array
    {
        return match ($this) {
            self::EmployerReview => [self::AutoCheck, self::Declined],
            self::AutoCheck => [self::Offered, self::OfficerReview],
            self::OfficerReview => [self::Offered, self::Declined],
            self::Offered => [self::Accepted, self::Withdrawn, self::Expired],
            self::Accepted => [self::PayingOut, self::Declined],
            self::PayingOut => [self::Active, self::PayoutFailed],
            self::PayoutFailed => [self::PayingOut, self::Declined],
            self::Active => [self::Overdue, self::Repaid],
            // Back to Active once nothing is late, or when the repayment that settled it was a
            // mistake and is reversed (Innocent, 24 December 2026).
            self::Overdue => [self::Repaid, self::Active],
            self::Repaid => [self::Active],
            self::Withdrawn, self::Expired, self::Declined => [],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return in_array($to, $this->allowedMoves(), true);
    }

    /**
     * Advances whose monthly repayment counts towards the 40% rule (SYSTEM_DESIGN.md
     * section 5.7): from the offer until it is repaid, so an offer not yet taken up still
     * holds its share of the limit.
     *
     * @return list<self>
     */
    public static function holdingLimit(): array
    {
        return [self::Offered, self::Accepted, self::PayingOut, self::PayoutFailed, self::Active, self::Overdue];
    }
}
