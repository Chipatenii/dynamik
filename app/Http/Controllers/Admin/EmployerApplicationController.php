<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Employers\Actions\ApproveEmployerApplication;
use App\Domain\Employers\Actions\RejectEmployerApplication;
use App\Domain\Employers\Actions\RequestApplicationChanges;
use App\Domain\Employers\Actions\ReviewEmployerDocument;
use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Enums\EmployerDocumentType;
use App\Domain\Employers\Exceptions\ApplicationReviewRefused;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Employers\Support\ApplicationRequirements;
use App\Domain\Employers\Support\ApplicationReview;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApplicationReasonRequest;
use App\Http\Requests\Admin\ApproveEmployerApplicationRequest;
use App\Http\Requests\Admin\ReviewApplicationDocumentRequest;
use App\Http\Support\CurrentStaff;
use App\Support\LusakaTime;
use App\Support\MoneyFormatter;
use App\Support\Text;
use Brick\Money\Money;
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
 * Employer applications for Dynamik (DYN-CR-002, PHASES.md P1-D4). Staff who approve or
 * manage employers see them; only the approve employers permission, given to the CEO and
 * the COO, reviews files and decides (SYSTEM_DESIGN.md section 6.6).
 */
final class EmployerApplicationController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): Response
    {
        self::authorizeView($request);

        $status = ApplicationStatus::tryFrom($request->string('status')->toString()) ?? ApplicationStatus::Submitted;

        // Drafts are the applicant's own until they are sent, so they are not listed.
        if ($status === ApplicationStatus::Draft) {
            $status = ApplicationStatus::Submitted;
        }

        $applications = EmployerApplication::query()
            ->where('status', $status->value)
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE, ['id', 'legal_name', 'pacra_number', 'total_employees', 'submitted_at', 'reviewed_at'])
            ->withQueryString();

        // Named "filter", not "status": "status" is the shared flash message prop.
        return Inertia::render('admin/employer-applications/index', [
            'filter' => $status->value,
            'applications' => $applications->through(static fn (EmployerApplication $application): array => [
                'id' => $application->id,
                'legalName' => $application->legal_name,
                'pacraNumber' => $application->pacra_number,
                'employees' => $application->total_employees,
                'submittedOn' => $application->submitted_at === null ? null : LusakaTime::formatForTable($application->submitted_at),
                'decidedOn' => $application->reviewed_at === null ? null : LusakaTime::formatForTable($application->reviewed_at),
            ]),
        ]);
    }

    public function show(Request $request, EmployerApplication $application): Response
    {
        self::authorizeView($request);

        // A draft is not with Dynamik yet.
        abort_if($application->status === ApplicationStatus::Draft, 404);

        $staff = CurrentStaff::user($request);
        $canReview = $staff->can(StaffPermission::ApproveEmployers->value) && ApplicationReview::isOpen($application);
        $managesEmployers = $staff->can(StaffPermission::ManageEmployers->value);
        $documents = $application->documents()->orderBy('id')->get();
        $linkExpires = now()->addMinutes(Config::integer('kyc.link_minutes'));
        $reviewer = $application->reviewed_by === null ? null : User::query()->whereKey($application->reviewed_by)->value('name');

        return Inertia::render('admin/employer-applications/show', [
            'application' => [
                'id' => $application->id,
                'status' => $application->status->value,
                'applicantRole' => $application->applicant_role->value,
                // False when they signed up with the emailed code, so staff call the number first.
                'phoneConfirmed' => $application->user->phone_verified_at !== null,
                'submittedOn' => $application->submitted_at === null ? null : LusakaTime::formatForTable($application->submitted_at),
                'decidedOn' => $application->reviewed_at === null ? null : LusakaTime::formatForTable($application->reviewed_at),
                'reviewer' => $reviewer,
                'decisionReason' => $application->decision_reason,
                'incorporationDate' => $application->incorporation_date === null ? null : LusakaTime::formatForText($application->incorporation_date),
                'answers' => self::answers($application),
                'staffSplitAddsUp' => ! ApplicationRequirements::missing($application)['staffSplit'],
            ],
            'canReview' => $canReview,
            'canApprove' => $canReview && ApplicationReview::canApprove($application),
            // After approval, staff who manage employers set the employer up (PHASES.md P1-D5).
            'canSetUp' => $managesEmployers && $application->status === ApplicationStatus::Approved && $application->employer_id === null,
            'employerUrl' => $managesEmployers && $application->employer_id !== null ? route('admin.employers.show', $application->employer_id) : null,
            'today' => LusakaTime::today()->toDateString(),
            'documents' => array_map(static fn (EmployerDocumentType $type): array => [
                'type' => $type->value,
                'required' => ApplicationRequirements::min($type) > 0,
                'documents' => $documents
                    ->filter(static fn (EmployerDocument $document): bool => $document->type === $type)
                    ->values()
                    ->map(static fn (EmployerDocument $document): array => [
                        'id' => $document->id,
                        'reviewStatus' => $document->review_status->value,
                        'rejectionReason' => $document->rejection_reason,
                        'uploadedOn' => $document->created_at === null ? null : LusakaTime::formatForTable($document->created_at),
                        // A short-lived signed link, so a copied address stops working (CLAUDE.md section 6, rule 14).
                        'url' => URL::temporarySignedRoute('admin.employer-applications.documents.show', $linkExpires, ['document' => $document->id]),
                    ])
                    ->all(),
            ], EmployerDocumentType::cases()),
        ]);
    }

    /**
     * Streams the file as a download, never shown inline (SECURITY.md item 6). The route
     * also needs a valid signature.
     */
    public function document(Request $request, EmployerDocument $document): StreamedResponse
    {
        self::authorizeView($request);

        $disk = Storage::disk(Config::string('kyc.disk'));

        abort_unless($disk->exists($document->path), 404);

        return $disk->download($document->path, 'employer-document-'.$document->id.'.'.$document->extension(), [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function reviewDocument(ReviewApplicationDocumentRequest $request, EmployerDocument $document, ReviewEmployerDocument $review): RedirectResponse
    {
        Gate::authorize(StaffPermission::ApproveEmployers->value);

        try {
            $review->handle($document, CurrentStaff::user($request), $request->decision(), $request->reason());
        } catch (ApplicationReviewRefused) {
            return back()->withErrors(['review' => Text::get('admin.application_not_open')]);
        }

        return back()->with('status', Text::get($request->decision() === DocumentReviewStatus::Accepted ? 'admin.document_accepted' : 'admin.document_rejected'));
    }

    public function approve(ApproveEmployerApplicationRequest $request, EmployerApplication $application, ApproveEmployerApplication $approve): RedirectResponse
    {
        Gate::authorize(StaffPermission::ApproveEmployers->value);

        try {
            $approve->handle($application, CurrentStaff::user($request), $request->incorporationDate());
        } catch (ApplicationReviewRefused) {
            return back()->withErrors(['review' => Text::get('admin.application_cannot_approve')]);
        }

        return redirect()->route('admin.employer-applications.index')->with('status', Text::get('admin.application_approved'));
    }

    public function requestChanges(ApplicationReasonRequest $request, EmployerApplication $application, RequestApplicationChanges $requestChanges): RedirectResponse
    {
        Gate::authorize(StaffPermission::ApproveEmployers->value);

        try {
            $requestChanges->handle($application, CurrentStaff::user($request), $request->reason());
        } catch (ApplicationReviewRefused) {
            return back()->withErrors(['review' => Text::get('admin.application_not_open')]);
        }

        return redirect()->route('admin.employer-applications.index')->with('status', Text::get('admin.application_changes_requested'));
    }

    public function reject(ApplicationReasonRequest $request, EmployerApplication $application, RejectEmployerApplication $reject): RedirectResponse
    {
        Gate::authorize(StaffPermission::ApproveEmployers->value);

        try {
            $reject->handle($application, CurrentStaff::user($request), $request->reason());
        } catch (ApplicationReviewRefused) {
            return back()->withErrors(['review' => Text::get('admin.application_not_open')]);
        }

        return redirect()->route('admin.employer-applications.index')->with('status', Text::get('admin.application_rejected'));
    }

    private static function authorizeView(Request $request): void
    {
        $staff = CurrentStaff::user($request);

        abort_unless(
            $staff->can(StaffPermission::ApproveEmployers->value) || $staff->can(StaffPermission::ManageEmployers->value),
            403,
        );
    }

    /**
     * The answers as the reviewer reads them: numbers formatted, amounts as ZMW and choices
     * as their stored values for the page to put into words.
     *
     * @return array<string, string|int|null>
     */
    private static function answers(EmployerApplication $application): array
    {
        $answers = [];

        foreach (EmployerApplication::ANSWERS as $field) {
            $value = $application->getAttribute($field);

            $answers[str_replace('_ngwee', '', $field)] = match (true) {
                $value === null => null,
                str_ends_with($field, '_ngwee') && is_int($value) => MoneyFormatter::format(Money::ofMinor($value, 'ZMW')),
                str_ends_with($field, '_phone') && is_string($value) => ZambianMobile::format($value),
                $value instanceof \BackedEnum => (string) $value->value,
                is_int($value), is_string($value) => $value,
                default => null,
            };
        }

        return $answers;
    }
}
