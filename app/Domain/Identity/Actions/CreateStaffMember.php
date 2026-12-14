<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\StaffAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Adds a staff member with one role (PHASES.md P1-09). Nobody, including the admin, ever
 * sets or sees their password: they choose it from the emailed link.
 */
final readonly class CreateStaffMember
{
    public function __construct(private SendPasswordLink $sendLink) {}

    public function handle(string $name, string $email, StaffRole $role, bool $sendInvitation = true, bool $canApproveEmployers = false): User
    {
        $user = DB::transaction(function () use ($name, $email, $role, $canApproveEmployers): User {
            $user = new User;
            $user->type = UserType::Staff;
            $user->name = $name;
            $user->email = strtolower($email);
            // Unusable until the staff member sets their own password.
            $user->password = Hash::make(Str::random(64));
            $user->is_active = true;
            $user->save();

            $user->assignRole($role->value);

            activity()->performedOn($user)->event('role_assigned')->withProperties(['attributes' => ['role' => $role->value]])->log('role_assigned');

            if ($canApproveEmployers) {
                StaffAccounts::setApprovesEmployers($user, true);
            }

            return $user;
        });

        if ($sendInvitation) {
            $this->sendLink->handle($user, Portal::Staff, invitation: true);
        }

        return $user;
    }
}
