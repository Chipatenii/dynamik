<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Employers\Actions\AddEmployerUser;
use App\Domain\Employers\Actions\SetEmployerUserActive;
use App\Domain\Employers\Exceptions\EmployerUserLimitReached;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Actions\ResetTwoFactor;
use App\Domain\Identity\Actions\SendPasswordLink;
use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployerUserRequest;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * An employer's portal users, at most max_portal_users active (PHASES.md P1-X2 and P1-D5), for admins.
 */
final class EmployerUserController extends Controller
{
    public function store(EmployerUserRequest $request, Employer $employer, AddEmployerUser $add, SendPasswordLink $sendLink): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        try {
            $user = $add->handle($employer, trim($request->string('name')->toString()), $request->string('email')->toString(), $request->phone());
        } catch (EmployerUserLimitReached) {
            return back()->withErrors(['users' => Text::get('admin.employer_user_limit')]);
        }

        try {
            $sendLink->handle($user, Portal::Employer, invitation: true);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('status', Text::get('admin.employer_user_added_no_email'));
        }

        return back()->with('status', Text::get('admin.employer_user_added'));
    }

    public function update(Request $request, EmployerUser $employerUser, SetEmployerUserActive $setActive): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        try {
            $setActive->handle($employerUser, $request->boolean('active'));
        } catch (EmployerUserLimitReached) {
            return back()->withErrors(['users' => Text::get('admin.employer_user_limit')]);
        }

        return back()->with('status', Text::get('admin.employer_user_updated'));
    }

    public function sendLink(EmployerUser $employerUser, SendPasswordLink $sendLink): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        $user = $employerUser->user;

        if (! $user->is_active) {
            return back()->withErrors(['users' => Text::get('admin.member_disabled')]);
        }

        try {
            $sendLink->handle($user, Portal::Employer, invitation: $user->email_verified_at === null);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['users' => Text::get('admin.email_failed')]);
        }

        return back()->with('status', Text::get('admin.link_sent'));
    }

    /**
     * For an employer user who lost their phone. Staff can never be reached through this
     * route, because the binding only finds users linked to an employer.
     */
    public function resetTwoFactor(EmployerUser $employerUser, ResetTwoFactor $reset): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageEmployers->value);

        $reset->handle($employerUser->user);

        return back()->with('status', Text::get('admin.two_factor_reset'));
    }
}
