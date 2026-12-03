<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Support;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Models\KycDocument;
use Illuminate\Support\Facades\Config;

/**
 * How many files each document type needs (config/kyc.php), and whether a borrower
 * has them all. Rejected files never count.
 */
final class DocumentRequirements
{
    public static function min(KycDocumentType $type): int
    {
        return Config::integer("kyc.documents.{$type->value}.min");
    }

    public static function max(KycDocumentType $type): int
    {
        return Config::integer("kyc.documents.{$type->value}.max");
    }

    /**
     * @return array<string, int> Files that count, by type.
     */
    public static function counts(Borrower $borrower): array
    {
        $counts = array_fill_keys(array_map(fn (KycDocumentType $type): string => $type->value, KycDocumentType::cases()), 0);

        $documents = $borrower->kycDocuments()
            ->where('review_status', '!=', DocumentReviewStatus::Rejected->value)
            ->get(['type']);

        foreach ($documents as $document) {
            $counts[$document->type->value]++;
        }

        return $counts;
    }

    /**
     * Where each document type stands, for the borrower dashboard (PHASES.md P1-07):
     * accepted, waiting (all files sent and with Dynamik), complete (enough files, not sent
     * for review yet), rejected (a file was not accepted and needs replacing) or needed.
     *
     * @return array<string, string>
     */
    public static function checklist(Borrower $borrower): array
    {
        $documents = $borrower->kycDocuments()->get(['type', 'review_status']);
        $states = [];

        foreach (KycDocumentType::cases() as $type) {
            $ofType = $documents->filter(fn (KycDocument $document): bool => $document->type === $type);
            $counted = $ofType->filter(fn (KycDocument $document): bool => $document->review_status !== DocumentReviewStatus::Rejected);

            $states[$type->value] = match (true) {
                $counted->count() < self::min($type) => $ofType->contains(fn (KycDocument $document): bool => $document->review_status === DocumentReviewStatus::Rejected)
                    ? 'rejected'
                    : 'needed',
                $counted->every(fn (KycDocument $document): bool => $document->review_status === DocumentReviewStatus::Accepted) => 'accepted',
                $borrower->kyc_status === KycStatus::Submitted => 'waiting',
                default => 'complete',
            };
        }

        return $states;
    }

    public static function isComplete(Borrower $borrower): bool
    {
        $counts = self::counts($borrower);

        foreach (KycDocumentType::cases() as $type) {
            if ($counts[$type->value] < self::min($type)) {
                return false;
            }
        }

        return true;
    }
}
