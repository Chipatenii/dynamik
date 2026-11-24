<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Support;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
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
