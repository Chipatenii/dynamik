<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Models\Advance;
use App\Domain\Reporting\Documents\AdvanceStatement;
use App\Domain\Reporting\Documents\ClosureLetter;
use App\Http\Controllers\Controller;
use App\Support\PdfDocument;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The PDFs a borrower downloads for one of their advances (PHASES.md P2-12 and P2-16).
 */
final class DocumentController extends Controller
{
    public function statement(Advance $advance, AdvanceStatement $statement): Response
    {
        Gate::authorize('view', $advance);
        abort_unless(AdvanceStatement::isAvailable($advance), 404);

        return PdfDocument::download('pdf.statement', $statement->data($advance), "dynamik-statement-{$advance->id}.pdf");
    }

    public function closureLetter(Advance $advance): Response
    {
        Gate::authorize('view', $advance);
        abort_unless(ClosureLetter::isAvailable($advance), 404);

        return PdfDocument::download('pdf.closure-letter', ClosureLetter::data($advance), "dynamik-closure-letter-{$advance->id}.pdf");
    }
}
