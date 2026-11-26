<?php

declare(strict_types=1);

namespace App\Http\Controllers\Borrower;

use App\Domain\Kyc\Actions\RemoveKycDocument;
use App\Domain\Kyc\Actions\UploadKycDocument;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Exceptions\DocumentLimitReached;
use App\Domain\Kyc\Exceptions\DuplicateDocument;
use App\Domain\Kyc\Exceptions\KycLocked;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Domain\Kyc\Models\KycDocument;
use App\Domain\Kyc\Support\DocumentRequirements;
use App\Http\Controllers\Controller;
use App\Http\Requests\Borrower\UploadKycDocumentRequest;
use App\Http\Support\CurrentBorrower;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * KYC documents captured once at registration (PHASES.md P1-06).
 */
final class KycDocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $borrower = CurrentBorrower::profile($request);
        Gate::authorize('view', $borrower);

        $documents = $borrower->kycDocuments()->orderBy('id')->get();
        $counts = DocumentRequirements::counts($borrower);
        $canChange = $borrower->kyc_status->allowsChanges();
        $linkExpires = now()->addMinutes(Config::integer('kyc.link_minutes'));

        return Inertia::render('borrower/documents', [
            'kycStatus' => $borrower->kyc_status->value,
            'canChange' => $canChange,
            'maxFileMegabytes' => intdiv(Config::integer('kyc.max_file_kilobytes'), 1024),
            'types' => array_map(fn (KycDocumentType $type): array => [
                'type' => $type->value,
                'max' => DocumentRequirements::max($type),
                'complete' => $counts[$type->value] >= DocumentRequirements::min($type),
                'canUpload' => $canChange && $counts[$type->value] < DocumentRequirements::max($type),
                'documents' => $documents
                    ->filter(fn (KycDocument $document): bool => $document->type === $type)
                    ->values()
                    ->map(fn (KycDocument $document): array => [
                        'id' => $document->id,
                        'reviewStatus' => $document->review_status->value,
                        'rejectionReason' => $document->rejection_reason,
                        'uploadedOn' => $document->created_at === null ? null : LusakaTime::formatForText($document->created_at),
                        // A short-lived signed link, so a copied address stops working (CLAUDE.md section 6, rule 14).
                        'url' => URL::temporarySignedRoute('borrower.documents.show', $linkExpires, ['document' => $document->id]),
                        'canRemove' => $canChange && $document->review_status === DocumentReviewStatus::Pending,
                    ])
                    ->all(),
            ], KycDocumentType::cases()),
        ]);
    }

    public function store(UploadKycDocumentRequest $request, UploadKycDocument $upload): RedirectResponse
    {
        $borrower = CurrentBorrower::profile($request);
        Gate::authorize('update', $borrower);

        try {
            $upload->handle($borrower, $request->documentType(), $request->document());
        } catch (KycLocked) {
            return back()->withErrors(['file' => Text::get('kyc.locked')]);
        } catch (DocumentLimitReached) {
            return back()->withErrors(['file' => Text::get('kyc.type_full')]);
        } catch (DuplicateDocument) {
            return back()->withErrors(['file' => Text::get('kyc.duplicate')]);
        } catch (UnreadableDocument $exception) {
            return back()->withErrors(['file' => $exception->tooLarge
                ? Text::get('kyc.image_too_large', ['megapixels' => Config::integer('kyc.image_max_megapixels')])
                : Text::get('kyc.file_unreadable')]);
        }

        $submitted = $borrower->refresh()->kyc_status === KycStatus::Submitted;

        return back()->with('status', Text::get($submitted ? 'kyc.submitted' : 'kyc.uploaded'));
    }

    /**
     * Streams the file from the private disk as a download, never shown inline
     * (SECURITY.md item 6). The route also needs a valid signature.
     */
    public function show(KycDocument $document): StreamedResponse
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

    public function destroy(KycDocument $document, RemoveKycDocument $remove): RedirectResponse
    {
        Gate::authorize('delete', $document);

        try {
            $remove->handle($document);
        } catch (KycLocked) {
            return back()->withErrors(['file' => Text::get('kyc.locked')]);
        }

        return back()->with('status', Text::get('kyc.removed'));
    }
}
