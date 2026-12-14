<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Actions\CreateStaffMember;
use App\Domain\Identity\Actions\ResetTwoFactor;
use App\Domain\Identity\Actions\SendPasswordLink;
use App\Domain\Identity\Actions\UpdateStaffMember;
use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Exceptions\StaffChangeRefused;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StaffMemberRequest;
use App\Http\Support\CurrentStaff;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Staff accounts and roles, for admins only (PHASES.md P1-09, SECURITY.md item 5).
 */
final class StaffController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(StaffPermission::ManageStaff->value);

        $staff = User::query()->where('type', UserType::Staff->value)->with(['roles', 'permissions'])->orderBy('name')->get();

        // Named "members", not "staff": "staff" is the shared prop the admin menu is built from.
        return Inertia::render('admin/staff/index', [
            'members' => $staff->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => $member->getRoleNames()->first(),
                'approvesEmployers' => $member->permissions->contains('name', StaffPermission::ApproveEmployers->value),
                'active' => $member->is_active,
                'twoFactor' => $member->two_factor_confirmed_at !== null,
                'passwordSet' => $member->email_verified_at !== null,
            ])->all(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize(StaffPermission::ManageStaff->value);

        return Inertia::render('admin/staff/form', ['member' => null, 'roles' => $this->roles()]);
    }

    public function store(StaffMemberRequest $request, CreateStaffMember $create, SendPasswordLink $sendLink): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageStaff->value);

        $member = $create->handle($request->string('name')->toString(), $request->string('email')->toString(), $request->role(), sendInvitation: false, canApproveEmployers: $request->canApproveEmployers() === true);

        try {
            $sendLink->handle($member, Portal::Staff, invitation: true);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('admin.staff.index')->with('status', Text::get('admin.staff_created_no_email'));
        }

        return redirect()->route('admin.staff.index')->with('status', Text::get('admin.staff_created'));
    }

    public function edit(User $member): Response
    {
        Gate::authorize(StaffPermission::ManageStaff->value);

        return Inertia::render('admin/staff/form', [
            'member' => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => $member->getRoleNames()->first(),
                'canApproveEmployers' => $member->hasDirectPermission(StaffPermission::ApproveEmployers->value),
                'active' => $member->is_active,
                'twoFactor' => $member->two_factor_confirmed_at !== null,
            ],
            'roles' => $this->roles(),
        ]);
    }

    public function update(StaffMemberRequest $request, User $member, UpdateStaffMember $update): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageStaff->value);

        try {
            $update->handle(CurrentStaff::user($request), $member, $request->string('name')->toString(), $request->role(), $request->boolean('active'), $request->canApproveEmployers());
        } catch (StaffChangeRefused) {
            return back()->withErrors(['active' => Text::get('admin.cannot_change_self')]);
        }

        return redirect()->route('admin.staff.index')->with('status', Text::get('admin.staff_updated'));
    }

    public function sendLink(User $member, SendPasswordLink $sendLink): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageStaff->value);

        if (! $member->is_active) {
            return back()->withErrors(['link' => Text::get('admin.member_disabled')]);
        }

        try {
            $sendLink->handle($member, Portal::Staff, invitation: $member->email_verified_at === null);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['link' => Text::get('admin.email_failed')]);
        }

        return back()->with('status', Text::get('admin.link_sent'));
    }

    public function resetTwoFactor(Request $request, User $member, ResetTwoFactor $reset): RedirectResponse
    {
        Gate::authorize(StaffPermission::ManageStaff->value);

        if (CurrentStaff::user($request)->is($member)) {
            return back()->withErrors(['twoFactor' => Text::get('admin.cannot_change_self')]);
        }

        $reset->handle($member);

        return back()->with('status', Text::get('admin.two_factor_reset'));
    }

    /**
     * @return list<string>
     */
    private function roles(): array
    {
        return array_map(fn (StaffRole $role): string => $role->value, StaffRole::cases());
    }
}
