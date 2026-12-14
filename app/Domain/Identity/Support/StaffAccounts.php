<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Looks up logins through the staff provider, which only ever finds staff users.
 */
final class StaffAccounts
{
    public static function provider(): UserProvider
    {
        return Auth::createUserProvider('staff')
            ?? throw new LogicException('The staff user provider is not configured.');
    }

    public static function find(int $id): ?User
    {
        $user = self::provider()->retrieveById($id);

        return $user instanceof User ? $user : null;
    }

    /**
     * Ends every session the user has open, for example after their account is disabled
     * or their password changes. Sessions are stored in the database in production.
     */
    public static function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    /**
     * The "Can approve employers" tick (SYSTEM_DESIGN.md section 6.6): a permission of its
     * own, not part of a role, logged like a role change.
     */
    public static function setApprovesEmployers(User $user, bool $approves): void
    {
        $permission = StaffPermission::ApproveEmployers->value;

        if ($approves) {
            $user->givePermissionTo($permission);
        } else {
            $user->revokePermissionTo($permission);
        }

        $event = $approves ? 'permission_given' : 'permission_removed';
        activity()->performedOn($user)->event($event)->withProperties(['attributes' => ['permission' => $permission]])->log($event);
    }
}
