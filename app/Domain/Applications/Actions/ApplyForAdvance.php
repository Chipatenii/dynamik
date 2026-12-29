<?php

declare(strict_types=1);

namespace App\Domain\Applications\Actions;

use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Data\AdvanceRequest;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\ApplicationRefused;
use App\Domain\Applications\Exceptions\DocumentsMissing;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Applications\Models\AdvanceEvent;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Applications\Support\ApplicationDocuments;
use App\Domain\Applications\Support\ApplicationTerms;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Models\Borrower;
use App\Support\LusakaTime;
use Illuminate\Support\Facades\DB;

/**
 * A borrower applies for an advance (PHASES.md P2-04, SYSTEM_DESIGN.md section 6.2). The
 * advance starts in Employer review with the declared net pay and the files uploaded for it
 * (section 6.8). No pricing is copied yet: that happens when the offer is made. Sending the
 * same form twice gives back the first advance.
 */
final readonly class ApplyForAdvance
{
    public function __construct(
        private ApplicationTerms $terms,
        private AdvanceNotifier $notifier,
    ) {}

    /**
     * @param  string  $applicationKey  One UUID per form, made by the server.
     *
     * @throws ApplicationRefused
     * @throws DocumentsMissing
     */
    public function handle(Borrower $borrower, AdvanceRequest $request, string $applicationKey): Advance
    {
        [$advance, $isNew] = DB::transaction(function () use ($borrower, $request, $applicationKey): array {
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
            $documents = $this->documents($locked, $employer);

            $advance->application_key = $applicationKey;
            $advance->save();

            AffordabilityAssessment::query()->create([
                'advance_id' => $advance->id,
                'declared_net_pay_ngwee' => AdvanceQuoter::ngwee($request->netPay),
                'other_loan_repayments_ngwee' => AdvanceQuoter::ngwee($request->otherLoanRepayments),
            ]);

            AdvanceDocument::query()->whereKey($documents)->update(['advance_id' => $advance->id]);

            AdvanceEvent::query()->create([
                'advance_id' => $advance->id,
                'from_status' => null,
                'to_status' => AdvanceStatus::EmployerReview,
                'actor_id' => $locked->user_id,
                'reason' => null,
            ]);

            return [$advance, true];
        });

        if ($isNew) {
            $this->notifier->moved($advance, AdvanceStatus::EmployerReview);
        }

        return $advance;
    }

    /**
     * The files this application takes with it, checked against the employer's ticks as they
     * are now. A file of a type no longer ticked is left behind for DeleteUnsentDocuments.
     *
     * @return list<int>
     *
     * @throws DocumentsMissing
     */
    private function documents(Borrower $borrower, Employer $employer): array
    {
        $waiting = ApplicationDocuments::waiting($borrower)->lockForUpdate()->get(['id', 'type']);
        $ids = [];
        $missing = [];

        foreach (ApplicationDocuments::requiredBy($employer) as $type) {
            $files = $waiting->filter(static fn (AdvanceDocument $document): bool => $document->type === $type);

            if ($files->count() < ApplicationDocuments::min($type)) {
                $missing[] = $type;
            }

            foreach ($files as $file) {
                $ids[] = $file->id;
            }
        }

        if ($missing !== []) {
            throw new DocumentsMissing($missing);
        }

        return $ids;
    }
}
