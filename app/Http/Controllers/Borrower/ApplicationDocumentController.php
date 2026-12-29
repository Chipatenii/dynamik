<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Applications\Actions\RemoveAdvanceDocument;
use App\Domain\Applications\Actions\UploadAdvanceDocument;
use App\Domain\Applications\Exceptions\ApplicationRefused;
use App\Domain\Applications\Exceptions\DocumentSubmitted;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Kyc\Exceptions\DocumentLimitReached;
use App\Domain\Kyc\Exceptions\DuplicateDocument;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\UploadAdvanceDocumentRequest;
use App\Http\Support\CurrentBorrower;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;

/**
 * The files on the application form, uploaded one at a time and kept until the application
 * is submitted (PHASES.md P2-19, SYSTEM_DESIGN.md section 6.8).
 */
final class ApplicationDocumentController extends Controller
{
    public function store(UploadAdvanceDocumentRequest $request, UploadAdvanceDocument $upload): RedirectResponse
    {
        $borrower = CurrentBorrower::profile($request);
        Gate::authorize('update', $borrower);

        try {
            $upload->handle($borrower, $request->documentType(), $request->document());
        } catch (ApplicationRefused $exception) {
            return back()->withErrors(['file' => Text::get($exception->messageKey, $exception->replace)]);
        } catch (DocumentLimitReached) {
            return back()->withErrors(['file' => Text::get('kyc.type_full')]);
        } catch (DuplicateDocument) {
            return back()->withErrors(['file' => Text::get('kyc.duplicate')]);
        } catch (UnreadableDocument $exception) {
            return back()->withErrors(['file' => $exception->tooLarge
                ? Text::get('kyc.image_too_large', ['megapixels' => Config::integer('kyc.image_max_megapixels')])
                : Text::get('kyc.file_unreadable')]);
        }

        return back()->with('status', Text::get('kyc.uploaded'));
    }

    public function destroy(AdvanceDocument $document, RemoveAdvanceDocument $remove): RedirectResponse
    {
        Gate::authorize('delete', $document);

        try {
            $remove->handle($document);
        } catch (DocumentSubmitted) {
            return back()->withErrors(['file' => Text::get('kyc.locked')]);
        }

        return back()->with('status', Text::get('kyc.removed'));
    }
}
