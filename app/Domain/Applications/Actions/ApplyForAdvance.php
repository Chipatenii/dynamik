<?php

declare(strict_types=1);

namespace App\Domain\Applications\Actions;

use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Data\AdvanceRequest;
use App\Domain\Applications\Enums\AdvanceDocument;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\ApplicationFileUnreadable;
use App\Domain\Applications\Exceptions\ApplicationRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceDocuments;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Applications\Support\ApplicationTerms;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Data\SanitizedDocument;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Domain\Kyc\Support\DocumentSanitizer;
use App\Support\LusakaTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * A borrower applies for an advance (PHASES.md P2-04, SYSTEM_DESIGN.md section 6.2). The
 * advance starts in Employer review with the declared net pay and the uploaded files. No
 * pricing is copied yet: that happens when the offer is made. Sending the same form twice
 * gives back the first advance.
 */
final readonly class ApplyForAdvance
{
    public function __construct(
        private ApplicationTerms $terms,
        private DocumentSanitizer $sanitizer,
        private AdvanceNotifier $notifier,
    ) {}

    /**
     * @param  string  $applicationKey  One UUID per form, made by the server.
     *
     * @throws ApplicationRefused
     * @throws ApplicationFileUnreadable
     */
    public function handle(Borrower $borrower, AdvanceRequest $request, string $applicationKey, UploadedFile $payslip, ?UploadedFile $preApprovalForm): Advance
    {
        // Decoding images is slow, so it happens before the row lock is taken.
        $documents = [$this->prepare(AdvanceDocument::Payslip, $payslip)];

        if ($preApprovalForm !== null) {
            $documents[] = $this->prepare(AdvanceDocument::PreApprovalForm, $preApprovalForm);
        }

        try {
            [$advance, $isNew] = DB::transaction(function () use ($borrower, $request, $applicationKey, $documents, $preApprovalForm): array {
                // The lock makes a double tap wait, then find the first advance.
                $locked = Borrower::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($borrower->id);
                $existing = Advance::query()->withoutGlobalScopes()->where('borrower_id', $locked->id)->where('application_key', $applicationKey)->first();

                if ($existing !== null) {
                    return [$existing, false];
                }

                $today = LusakaTime::today();
                $employer = $this->terms->employer($locked, $today);
                $advance = $this->terms->draft($locked, $employer, $request, $today);
                $this->terms->figures($advance, $employer, $request, $today);

                // The setting may have changed after the form was opened (section 6.8).
                if ($employer->pre_approval_form_required && $preApprovalForm === null) {
                    throw new ApplicationRefused(AdvanceDocument::PreApprovalForm->value, 'borrower.apply_pre_approval_form_required');
                }

                $advance->application_key = $applicationKey;
                $advance->save();

                $assessment = new AffordabilityAssessment([
                    'advance_id' => $advance->id,
                    'declared_net_pay_ngwee' => AdvanceQuoter::ngwee($request->netPay),
                    'other_loan_repayments_ngwee' => AdvanceQuoter::ngwee($request->otherLoanRepayments),
                ]);

                foreach ($documents as [$type, $document, $path]) {
                    if (! AdvanceDocuments::disk()->put($path, $document->bytes)) {
                        throw new RuntimeException('The document could not be saved.');
                    }

                    $assessment->forceFill(AdvanceDocuments::columns($type, $document, $path));
                }

                $assessment->save();

                AdvanceEvent::query()->create([
                    'advance_id' => $advance->id,
                    'from_status' => null,
                    'to_status' => AdvanceStatus::EmployerReview,
                    'actor_id' => $locked->user_id,
                    'reason' => null,
                ]);

                return [$advance, true];
            });
        } catch (Throwable $exception) {
            // A refused or failed application never leaves a file behind.
            AdvanceDocuments::disk()->delete(array_column($documents, 2));

            throw $exception;
        }

        if ($isNew) {
            $this->notifier->moved($advance, AdvanceStatus::EmployerReview);
        }

        return $advance;
    }

    /**
     * @return array{0: AdvanceDocument, 1: SanitizedDocument, 2: string} The checked file and its new path.
     *
     * @throws ApplicationFileUnreadable
     */
    private function prepare(AdvanceDocument $type, UploadedFile $file): array
    {
        try {
            $document = $this->sanitizer->sanitize($file);

            return [$type, $document, AdvanceDocuments::newPath($document)];
        } catch (UnreadableDocument $exception) {
            throw new ApplicationFileUnreadable($type, $exception->tooLarge);
        }
    }
}
