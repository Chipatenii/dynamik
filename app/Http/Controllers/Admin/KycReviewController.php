<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Kyc\Actions\ApproveKyc;
use App\Domain\Kyc\Actions\ReturnKycDocuments;
use App\Domain\Kyc\Actions\ReviewKycDocument;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Exceptions\KycReviewRefused;
use App\Domain\Kyc\Models\KycDocument;
use App\Domain\Kyc\Support\KycReview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewDocumentRequest;
use App\Http\Support\CurrentStaff;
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
 * KYC review by loan officers (PHASES.md P1-08). Anyone who can view borrowers sees the
 * queue and the files. Only the review kyc permission can accept, not accept, approve or
 * send documents back (SECURITY.md item 5).
 */
final class KycReviewController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(StaffPermission::ViewBorrowers->value);

        $borrowers = Borrower::query()
            ->where('kyc_status', KycStatus::Submitted->value)
            ->with('user:id,name,phone')
            ->withCount(['kycDocuments as pending_count' => fn ($query) => $query->where('review_status', DocumentReviewStatus::Pending->value)])
            ->withMax('kycDocuments as last_upload_at', 'created_at')
            ->orderBy('last_upload_at')
            ->paginate(25);

        return Inertia::render('admin/kyc/index', [
            'borrowers' => $borrowers->through(fn (Borrower $borrower): array => [
                'id' => $borrower->id,
                'name' => $borrower->user->name,
                'phone' => $borrower->user->phone === null ? null : ZambianMobile::format($borrower->user->phone),
                'waitingSince' => is_string($borrower->getAttribute('last_upload_at'))
                    ? LusakaTime::formatForTable(LusakaTime::parseDatabase($borrower->getAttribute('last_upload_at')))
                    : null,
                'pendingCount' => (int) $borrower->getAttribute('pending_count'),
            ]),
        ]);
    }

    public function show(Request $request, Borrower $borrower): Response
    {
        Gate::authorize(StaffPermission::ViewBorrowers->value);

        $staff = CurrentStaff::user($request);
        $canReview = $staff->can(StaffPermission::ReviewKyc->value) && $borrower->kyc_status === KycStatus::Submitted;
        $documents = $borrower->kycDocuments()->orderBy('id')->get();
        $linkExpires = now()->addMinutes(Config::integer('kyc.link_minutes'));

        return Inertia::render('admin/kyc/show', [
            'borrower' => [
                'id' => $borrower->id,
                'name' => $borrower->user->name,
                'phone' => $borrower->user->phone === null ? null : ZambianMobile::format($borrower->user->phone),
                // Shown only to loan officers, who compare it with the NRC copy.
                'nrc' => $staff->can(StaffPermission::ReviewKyc->value) ? $borrower->nrc : null,
                'kycStatus' => $borrower->kyc_status->value,
            ],
            'canReview' => $canReview,
            'canApprove' => $canReview && KycReview::canApprove($borrower),
            'canReturn' => $canReview && KycReview::canReject($borrower),
            'types' => array_map(fn (KycDocumentType $type): array => [
                'type' => $type->value,
                'documents' => $documents
                    ->filter(fn (KycDocument $document): bool => $document->type === $type)
                    ->values()
                    ->map(fn (KycDocument $document): array => [
                        'id' => $document->id,
                        'reviewStatus' => $document->review_status->value,
                        'rejectionReason' => $document->rejection_reason,
                        'uploadedOn' => $document->created_at === null ? null : LusakaTime::formatForTable($document->created_at),
                        'url' => URL::temporarySignedRoute('admin.kyc.documents.show', $linkExpires, ['document' => $document->id]),
                    ])
                    ->all(),
            ], KycDocumentType::cases()),
        ]);
    }

    /**
     * Streams the file as a download, never shown inline (SECURITY.md item 6).
     */
    public function document(KycDocument $document): StreamedResponse
    {
        Gate::authorize(StaffPermission::ViewBorrowers->value);

        $disk = Storage::disk(Config::string('kyc.disk'));

        abort_unless($disk->exists($document->path), 404);

        return $disk->download($document->path, 'document-'.$document->id.'.'.$document->extension(), [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(ReviewDocumentRequest $request, KycDocument $document, ReviewKycDocument $review): RedirectResponse
    {
        Gate::authorize(StaffPermission::ReviewKyc->value);

        try {
            $review->handle($document, CurrentStaff::user($request), $request->decision(), $request->reason());
        } catch (KycReviewRefused) {
            return back()->withErrors(['review' => Text::get('admin.review_closed')]);
        }

        return back()->with('status', Text::get($request->decision() === DocumentReviewStatus::Accepted ? 'admin.document_accepted' : 'admin.document_rejected'));
    }

    public function approve(Borrower $borrower, ApproveKyc $approve): RedirectResponse
    {
        Gate::authorize(StaffPermission::ReviewKyc->value);

        try {
            $approve->handle($borrower);
        } catch (KycReviewRefused) {
            return back()->withErrors(['review' => Text::get('admin.cannot_approve')]);
        }

        return redirect()->route('admin.kyc.index')->with('status', Text::get('admin.kyc_approved'));
    }

    public function returnDocuments(Borrower $borrower, ReturnKycDocuments $return): RedirectResponse
    {
        Gate::authorize(StaffPermission::ReviewKyc->value);

        try {
            $return->handle($borrower);
        } catch (KycReviewRefused) {
            return back()->withErrors(['review' => Text::get('admin.cannot_return')]);
        }

        return redirect()->route('admin.kyc.index')->with('status', Text::get('admin.kyc_returned'));
    }
}
