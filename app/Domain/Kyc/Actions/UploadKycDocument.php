<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Actions;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Exceptions\DocumentLimitReached;
use App\Domain\Kyc\Exceptions\DuplicateDocument;
use App\Domain\Kyc\Exceptions\KycLocked;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Domain\Kyc\Models\KycDocument;
use App\Domain\Kyc\Support\DocumentRequirements;
use App\Domain\Kyc\Support\DocumentSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Stores one KYC file on the private disk under a random name, and submits KYC for
 * review once every required file is there (PHASES.md P1-06).
 */
final class UploadKycDocument
{
    public function __construct(private readonly DocumentSanitizer $sanitizer) {}

    /**
     * @throws KycLocked
     * @throws DocumentLimitReached
     * @throws DuplicateDocument
     * @throws UnreadableDocument
     */
    public function handle(Borrower $borrower, KycDocumentType $type, UploadedFile $file): KycDocument
    {
        // Decoding images is slow, so it happens before the row lock is taken.
        $document = $this->sanitizer->sanitize($file);
        $sha256 = hash('sha256', $document->bytes);
        $disk = Storage::disk(Config::string('kyc.disk'));
        $path = Config::string('kyc.directory').'/'.bin2hex(random_bytes(20)).'.'.$document->extension;

        try {
            return DB::transaction(function () use ($borrower, $type, $document, $sha256, $disk, $path): KycDocument {
                $borrower = Borrower::query()->lockForUpdate()->findOrFail($borrower->id);

                if (! $borrower->kyc_status->allowsChanges()) {
                    throw new KycLocked;
                }

                if (DocumentRequirements::counts($borrower)[$type->value] >= DocumentRequirements::max($type)) {
                    throw new DocumentLimitReached;
                }

                if ($borrower->kycDocuments()->where('sha256', $sha256)->exists()) {
                    throw new DuplicateDocument;
                }

                if (! $disk->put($path, $document->bytes)) {
                    throw new RuntimeException('The document could not be saved.');
                }

                $stored = $borrower->kycDocuments()->create([
                    'type' => $type,
                    'path' => $path,
                    'mime_type' => $document->mimeType,
                    'size_bytes' => strlen($document->bytes),
                    'sha256' => $sha256,
                ]);

                if (DocumentRequirements::isComplete($borrower)) {
                    $borrower->kyc_status = KycStatus::Submitted;
                    $borrower->save();
                }

                return $stored;
            });
        } catch (Throwable $exception) {
            // A refused or failed upload never leaves a file behind.
            $disk->delete($path);

            throw $exception;
        }
    }
}
