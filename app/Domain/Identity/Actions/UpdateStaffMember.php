<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Exceptions\StaffChangeRefused;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\StaffAccounts;
use Illuminate\Support\Facades\DB;

/**
 * Changes a staff member's name, role or access (PHASES.md P1-09). Disabling an account
 * ends its sessions at once (SECURITY.md item 5). An admin cannot disable themselves or
 * change their own role, so the team can never lock itself out, nor give themselves the
 * right to approve employers (SYSTEM_DESIGN.md section 6.6).
 */
final class UpdateStaffMember
{
    /**
     * @throws StaffChangeRefused
     */
    public function handle(User $actor, User $member, string $name, StaffRole $role, bool $active, ?bool $canApproveEmployers = null): void
    {
        $currentRole = $member->getRoleNames()->first();
        $approves = $member->hasDirectPermission(StaffPermission::ApproveEmployers->value);
        $approvalChanges = $canApproveEmployers !== null && $canApproveEmployers !== $approves;

        if ($actor->is($member) && (! $active || $currentRole !== $role->value || $approvalChanges)) {
            throw new StaffChangeRefused('Staff cannot disable themselves or change their own role or approval right.');
        }

        DB::transaction(function () use ($member, $name, $role, $active, $currentRole, $approvalChanges, $canApproveEmployers): void {
            $member = User::query()->lockForUpdate()->findOrFail($member->id);
            $member->name = $name;
            $member->is_active = $active;
            $member->save();

            if ($currentRole !== $role->value) {
                $member->syncRoles([$role->value]);

                activity()->performedOn($member)->event('role_changed')->withProperties([
                    'old' => ['role' => $currentRole],
                    'attributes' => ['role' => $role->value],
                ])->log('role_changed');
            }

            if ($approvalChanges) {
                StaffAccounts::setApprovesEmployers($member, $canApproveEmployers === true);
            }

            if (! $active) {
                StaffAccounts::endSessions($member);
            }
        });
    }
}
