<?php

declare(strict_types=1);

namespace App\Domain\Applications\Enums;

/**
 * The advance states approved on 25 November 2026 (SYSTEM_DESIGN.md section 6.2). This is
 * the one place the allowed moves are listed; any other move is refused (CLAUDE.md
 * section 5, rule 5). PHASES.md P1-C6 writes the actions from Auto check to Active; the
 * moves before and after them come with Phase 2.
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
    case Extended = 'extended';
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
            self::Accepted => [self::PayingOut],
            self::PayingOut => [self::Active, self::PayoutFailed],
            self::PayoutFailed => [self::PayingOut],
            self::Active => [self::Extended, self::Overdue, self::Repaid],
            self::Extended => [self::Active],
            self::Overdue => [self::Repaid],
            self::Withdrawn, self::Expired, self::Declined, self::Repaid => [],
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
        return [self::Offered, self::Accepted, self::PayingOut, self::PayoutFailed, self::Active, self::Extended, self::Overdue];
    }
}
