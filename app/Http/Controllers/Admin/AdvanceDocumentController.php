<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Applications\Enums\AdvanceDocument;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\AdvanceDocuments;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The payslip and pre-approval form uploaded with an application (PHASES.md P2-04 and P2-18).
 * Streams the file as a download, never shown inline (SECURITY.md item 6). The route also
 * needs a valid signature.
 */
final class AdvanceDocumentController extends Controller
{
    public function __invoke(Advance $advance, AdvanceDocument $document): StreamedResponse
    {
        Gate::authorize('viewDocument', [$advance, $document]);

        return AdvanceDocuments::download($advance, $document);
    }
}
