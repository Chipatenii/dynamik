<?php

declare(strict_types=1);

namespace App\Domain\Applications\Actions;

use App\Domain\Applications\Enums\AdvanceDocumentType;
use App\Domain\Applications\Exceptions\ApplicationRefused;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Applications\Support\AdvanceDocuments;
use App\Domain\Applications\Support\ApplicationDocuments;
use App\Domain\Applications\Support\ApplicationTerms;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Exceptions\DocumentLimitReached;
use App\Domain\Kyc\Exceptions\DuplicateDocument;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Domain\Kyc\Support\DocumentSanitizer;
use App\Support\LusakaTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Keeps one file for an application the borrower has not submitted yet (PHASES.md P2-19,
 * SYSTEM_DESIGN.md section 6.8), with the same checks as KYC: PDF, JPEG or PNG only, images
 * re-encoded, never the client's file name (CLAUDE.md section 6, rules 14 and 15).
 */
final readonly class UploadAdvanceDocument
{
    public function __construct(
        private ApplicationTerms $terms,
        private DocumentSanitizer $sanitizer,
    ) {}

    /**
     * @throws ApplicationRefused
     * @throws DocumentLimitReached
     * @throws DuplicateDocument
     * @throws UnreadableDocument
     */
    public function handle(Borrower $borrower, AdvanceDocumentType $type, UploadedFile $file): AdvanceDocument
    {
        // Decoding images is slow, so it happens before the row lock is taken.
        $document = $this->sanitizer->sanitize($file);
        $sha256 = hash('sha256', $document->bytes);
        $path = AdvanceDocuments::newPath($document);

        try {
            return DB::transaction(function () use ($borrower, $type, $document, $sha256, $path): AdvanceDocument {
                $locked = Borrower::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($borrower->id);
                $employer = $this->terms->employer($locked, LusakaTime::today());

                // The employer's ticks may have changed after the page was opened.
                if (! in_array($type, ApplicationDocuments::requiredBy($employer), true)) {
                    throw new ApplicationRefused(ApplicationRefused::FIELD, 'borrower.apply_reload');
                }

                $waiting = ApplicationDocuments::waiting($locked)->get(['id', 'type', 'sha256']);

                if ($waiting->filter(static fn (AdvanceDocument $kept): bool => $kept->type === $type)->count() >= ApplicationDocuments::max($type)) {
                    throw new DocumentLimitReached;
                }

                if ($waiting->contains('sha256', $sha256)) {
                    throw new DuplicateDocument;
                }

                if (! AdvanceDocuments::disk()->put($path, $document->bytes)) {
                    throw new RuntimeException('The document could not be saved.');
                }

                return AdvanceDocument::query()->create([
                    'borrower_id' => $locked->id,
                    'type' => $type,
                    'path' => $path,
                    'mime_type' => $document->mimeType,
                    'size_bytes' => strlen($document->bytes),
                    'sha256' => $sha256,
                ]);
            });
        } catch (Throwable $exception) {
            // A refused or failed upload never leaves a file behind.
            AdvanceDocuments::disk()->delete($path);

            throw $exception;
        }
    }
}
