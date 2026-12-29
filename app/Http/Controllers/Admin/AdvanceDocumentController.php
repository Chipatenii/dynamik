<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Applications\Support\AdvanceDocuments;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A file uploaded with an application (PHASES.md P2-04 and P2-19). Streams it as a download,
 * never shown inline (SECURITY.md item 6). The route finds only this advance's files and also
 * needs a valid signature.
 */
final class AdvanceDocumentController extends Controller
{
    public function __invoke(Advance $advance, AdvanceDocument $document): StreamedResponse
    {
        Gate::authorize('viewDocument', [$advance, $document->type]);

        return AdvanceDocuments::download($document);
    }
}
