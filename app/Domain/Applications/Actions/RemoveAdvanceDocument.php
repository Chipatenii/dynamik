<?php

declare(strict_types=1);

namespace App\Domain\Applications\Actions;

use App\Domain\Applications\Exceptions\DocumentSubmitted;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Applications\Support\AdvanceDocuments;
use App\Domain\Identity\Models\Borrower;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a file that was never sent with an application (SYSTEM_DESIGN.md section 6.8): the
 * borrower removes it, or DeleteUnsentDocuments does after 24 hours. The borrower row is
 * locked first, as when applying, so a file being submitted is never deleted.
 */
final class RemoveAdvanceDocument
{
    /**
     * @throws DocumentSubmitted
     */
    public function handle(AdvanceDocument $document): void
    {
        $path = DB::transaction(static function () use ($document): ?string {
            Borrower::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($document->borrower_id);
            $locked = AdvanceDocument::query()->lockForUpdate()->find($document->id);

            if ($locked === null) {
                return null;
            }

            if ($locked->advance_id !== null) {
                throw new DocumentSubmitted;
            }

            $locked->delete();

            return $locked->path;
        });

        // The file goes only once its record is gone for good.
        if ($path !== null) {
            AdvanceDocuments::disk()->delete($path);
        }
    }
}
