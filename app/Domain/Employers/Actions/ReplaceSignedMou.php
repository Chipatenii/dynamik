<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Support\SignedMou;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Domain\Kyc\Support\DocumentSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Uploads or replaces an employer's signed MOU from the employer's page (PHASES.md P1-D5).
 * Optional for employers added directly (Innocent, 14 Dec 2026). The file it replaces is
 * deleted once the new one is recorded; the activity log keeps each file's hash.
 */
final readonly class ReplaceSignedMou
{
    public function __construct(private DocumentSanitizer $sanitizer) {}

    /**
     * @throws UnreadableDocument
     */
    public function handle(Employer $employer, User $staff, UploadedFile $file): void
    {
        // Decoding images is slow, so it happens before the row lock is taken.
        $document = $this->sanitizer->sanitize($file);
        $path = SignedMou::newPath($document);

        try {
            $previous = DB::transaction(function () use ($employer, $staff, $document, $path): ?string {
                $locked = Employer::query()->lockForUpdate()->findOrFail($employer->id);
                $previous = $locked->signed_mou_path;

                SignedMou::store($locked, $document, $path, $staff);
                $locked->save();

                return $previous;
            });
        } catch (Throwable $exception) {
            SignedMou::disk()->delete($path);

            throw $exception;
        }

        if ($previous !== null) {
            SignedMou::disk()->delete($previous);
        }
    }
}
