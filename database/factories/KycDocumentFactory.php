<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Models\KycDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A record only. Tests that need the file itself upload one.
 *
 * @extends Factory<KycDocument>
 */
class KycDocumentFactory extends Factory
{
    protected $model = KycDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $bytes = random_bytes(16);

        return [
            'borrower_id' => Borrower::factory(),
            'type' => KycDocumentType::Nrc,
            'path' => 'kyc/'.bin2hex(random_bytes(20)).'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'review_status' => DocumentReviewStatus::Pending,
        ];
    }
}
