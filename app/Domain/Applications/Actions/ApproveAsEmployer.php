<?php

declare(strict_types=1);

namespace App\Domain\Applications\Actions;

use App\Domain\Affordability\Models\AffordabilityAssessment;
use App\Domain\Applications\Data\EmployerReview;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Exceptions\UndertakingNotApproved;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Applications\Support\EmployerUndertaking;
use App\Domain\Decisioning\Actions\RunAdvanceRules;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The employer approves an advance (PHASES.md P2-X1, SYSTEM_DESIGN.md section 6.2). Its
 * answers are saved and the automatic rules run in the same transaction, so an advance is
 * never left between the two.
 */
final readonly class ApproveAsEmployer
{
    public function __construct(private RunAdvanceRules $rules, private AdvanceNotifier $notifier) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     * @throws UndertakingNotApproved
     */
    public function handle(Advance $advance, User $employerUser, EmployerReview $review): Advance
    {
        if (! $employerUser->can('reviewAsEmployer', $advance)) {
            throw new AuthorizationException('Only the borrower\'s employer can approve this advance.');
        }

        if (! EmployerUndertaking::canBeAccepted()) {
            throw new UndertakingNotApproved('The employer undertaking is not approved yet.');
        }

        return DB::transaction(function () use ($advance, $employerUser, $review): Advance {
            $moved = AdvanceTransitions::move($advance, AdvanceStatus::AutoCheck, $employerUser->id, null, static function (Advance $locked) use ($employerUser, $review): void {
                $assessment = AffordabilityAssessment::query()->where('advance_id', $locked->id)->lockForUpdate()->firstOrFail();
                $assessment->confirmed_net_pay_ngwee = AdvanceQuoter::ngwee($review->netPay);
                $assessment->confirmed_by = $employerUser->id;
                $assessment->confirmed_at = now()->toImmutable();
                $assessment->past_probation = $review->pastProbation;
                $assessment->employment_type = $review->employmentType;
                $assessment->contract_end_date = $review->contractEndDate;
                $assessment->undertaking_version = EmployerUndertaking::version();
                $assessment->save();
            }, from: [AdvanceStatus::EmployerReview]);

            $this->notifier->moved($moved, AdvanceStatus::AutoCheck);

            return $this->rules->handle($moved);
        });
    }
}
