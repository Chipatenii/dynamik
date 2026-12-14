<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employer;

use App\Domain\Employers\Actions\RemoveEmployerDocument;
use App\Domain\Employers\Actions\UploadEmployerDocument;
use App\Domain\Employers\Exceptions\ApplicationLocked;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Exceptions\DocumentLimitReached;
use App\Domain\Kyc\Exceptions\DuplicateDocument;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employer\UploadEmployerDocumentRequest;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Company documents on the application (DYN-CR-002, PHASES.md P1-D3). The files sit on the
 * private disk and open only through a short-lived signed link.
 */
final class ApplicationDocumentController extends Controller
{
    public function store(UploadEmployerDocumentRequest $request, UploadEmployerDocument $upload): RedirectResponse
    {
        $user = self::user($request);
        $application = EmployerApplication::query()->where('user_id', $user->id)->firstOrFail();
        Gate::authorize('update', $application);

        try {
            $upload->handle($application, $user, $request->documentType(), $request->document());
        } catch (ApplicationLocked) {
            return back()->withErrors(['file' => Text::get('employer.application_locked')]);
        } catch (DocumentLimitReached) {
            return back()->withErrors(['file' => Text::get('kyc.type_full')]);
        } catch (DuplicateDocument) {
            return back()->withErrors(['file' => Text::get('kyc.duplicate')]);
        } catch (UnreadableDocument $exception) {
            return back()->withErrors(['file' => $exception->tooLarge
                ? Text::get('kyc.image_too_large', ['megapixels' => Config::integer('kyc.image_max_megapixels')])
                : Text::get('kyc.file_unreadable')]);
        }

        return back()->with('status', Text::get('employer.document_uploaded'));
    }

    /**
     * Streams the file from the private disk as a download, never shown inline
     * (SECURITY.md item 6). The route also needs a valid signature.
     */
    public function show(EmployerDocument $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        $disk = Storage::disk(Config::string('kyc.disk'));

        abort_unless($disk->exists($document->path), 404);

        return $disk->download($document->path, 'document.'.$document->extension(), [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, EmployerDocument $document, RemoveEmployerDocument $remove): RedirectResponse
    {
        Gate::authorize('delete', $document);

        try {
            $remove->handle($document, self::user($request));
        } catch (ApplicationLocked) {
            return back()->withErrors(['file' => Text::get('employer.application_locked')]);
        }

        return back()->with('status', Text::get('employer.document_removed'));
    }

    private static function user(Request $request): User
    {
        $user = $request->user('employer');

        return $user instanceof User ? $user : throw new LogicException('The auth middleware runs first.');
    }
}
