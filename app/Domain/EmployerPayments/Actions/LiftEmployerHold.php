<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Actions;

use App\Domain\EmployerPayments\Exceptions\RemittanceRefused;
use App\Domain\EmployerPayments\Notifications\RemittanceNotifier;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The CEO or the COO lets an employer's staff apply again, with a reason (PHASES.md P2-E5).
 * The paydays that caused the hold cannot cause another. A later unpaid one can.
 */
final readonly class LiftEmployerHold
{
    public function __construct(private RemittanceNotifier $notifier) {}

    /**
     * @throws AuthorizationException
     * @throws RemittanceRefused
     */
    public function handle(Employer $employer, User $approver, string $reason): void
    {
        if (! $approver->can(StaffPermission::ApproveEmployers->value)) {
            throw new AuthorizationException('Only the CEO or the COO can lift a hold.');
        }

        DB::transaction(function () use ($employer, $approver, $reason): void {
            $locked = Employer::query()->lockForUpdate()->findOrFail($employer->id);

            if ($locked->status !== EmployerStatus::OnHold) {
                throw new RemittanceRefused('hold_not_on');
            }

            $locked->status = EmployerStatus::Active;
            $locked->hold_reason = null;
            $locked->save();

            activity()->performedOn($locked)->causedBy($approver)->event('hold_lifted')->withProperties(['attributes' => ['reason' => $reason]])->log('hold_lifted');
        });

        $this->notifier->holdLifted($employer);
    }
}
