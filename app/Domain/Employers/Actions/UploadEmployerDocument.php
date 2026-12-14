<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Enums\EmployerDocumentType;
use App\Domain\Employers\Exceptions\ApplicationLocked;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Employers\Support\ApplicationOwner;
use App\Domain\Employers\Support\ApplicationRequirements;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Exceptions\DocumentLimitReached;
use App\Domain\Kyc\Exceptions\DuplicateDocument;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Domain\Kyc\Support\DocumentSanitizer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Stores one company document on the private disk under a random name (P1-D3), with the
 * same checks as borrower KYC: PDF, JPEG or PNG only, images re-encoded, never the
 * client's file name (CLAUDE.md section 6, rules 14 and 15).
 */
final readonly class UploadEmployerDocument
{
    public function __construct(private DocumentSanitizer $sanitizer) {}

    /**
     * @throws ApplicationLocked
     * @throws AuthorizationException
     * @throws DocumentLimitReached
     * @throws DuplicateDocument
     * @throws UnreadableDocument
     */
    public function handle(EmployerApplication $application, User $applicant, EmployerDocumentType $type, UploadedFile $file): EmployerDocument
    {
        ApplicationOwner::assert($application, $applicant);

        // Decoding images is slow, so it happens before the row lock is taken.
        $document = $this->sanitizer->sanitize($file);
        $sha256 = hash('sha256', $document->bytes);
        $disk = Storage::disk(Config::string('kyc.disk'));
        $path = Config::string('employers.directory').'/'.bin2hex(random_bytes(20)).'.'.$document->extension;

        try {
            return DB::transaction(function () use ($application, $type, $document, $sha256, $disk, $path): EmployerDocument {
                $locked = EmployerApplication::query()->lockForUpdate()->findOrFail($application->id);

                if (! $locked->status->allowsChanges()) {
                    throw new ApplicationLocked('This application is with Dynamik and cannot be changed.');
                }

                if (ApplicationRequirements::counts($locked)[$type->value] >= ApplicationRequirements::max($type)) {
                    throw new DocumentLimitReached;
                }

                if ($locked->documents()->where('sha256', $sha256)->exists()) {
                    throw new DuplicateDocument;
                }

                if (! $disk->put($path, $document->bytes)) {
                    throw new RuntimeException('The document could not be saved.');
                }

                return EmployerDocument::query()->create([
                    'employer_application_id' => $locked->id,
                    'type' => $type,
                    'path' => $path,
                    'mime_type' => $document->mimeType,
                    'size_bytes' => strlen($document->bytes),
                    'sha256' => $sha256,
                ]);
            });
        } catch (Throwable $exception) {
            // Nothing is left on disk for a document that was not recorded.
            $disk->delete($path);

            throw $exception;
        }
    }
}
