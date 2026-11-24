<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Actions;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Exceptions\KycLocked;
use App\Domain\Kyc\Models\KycDocument;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a file the borrower uploaded by mistake. Only files nobody has reviewed yet,
 * and never while KYC is under review or approved.
 */
final class RemoveKycDocument
{
    /**
     * @throws KycLocked
     */
    public function handle(KycDocument $document): void
    {
        $path = DB::transaction(function () use ($document): string {
            $borrower = Borrower::query()->lockForUpdate()->findOrFail($document->borrower_id);
            $document = KycDocument::query()->lockForUpdate()->findOrFail($document->id);

            if (! $borrower->kyc_status->allowsChanges() || $document->review_status !== DocumentReviewStatus::Pending) {
                throw new KycLocked;
            }

            $document->delete();

            return $document->path;
        });

        // The file goes only once its record is gone for good.
        Storage::disk(Config::string('kyc.disk'))->delete($path);
    }
}
