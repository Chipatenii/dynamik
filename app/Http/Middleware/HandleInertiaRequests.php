<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Support\CurrentEmployer;
use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // A one-off confirmation such as "We sent a new code." Never personal data.
            'status' => fn (): ?string => is_string($status = $request->session()->get('status')) ? $status : null,
            // How long until a new code can be asked for, so the message can count down.
            'codeWait' => fn (): ?array => is_array($wait = $request->session()->get('code_wait')) ? $wait : null,
            // The logged-in staff member's name and permissions, for the staff menu. Pages
            // and actions still check permissions on the server.
            'staff' => function () use ($request): ?array {
                $user = $request->user('staff');

                if (! $user instanceof User || ! $request->routeIs('admin.*')) {
                    return null;
                }

                return [
                    'name' => $user->name,
                    'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
                ];
            },
            // The logged-in employer user and their employer, for the employer portal menu.
            'employerUser' => function () use ($request): ?array {
                $user = $request->user('employer');

                if (! $user instanceof User || ! $request->routeIs('employer.*')) {
                    return null;
                }

                $employerId = CurrentEmployer::id();

                return [
                    'name' => $user->name,
                    'employer' => $employerId === null ? null : Employer::query()->whereKey($employerId)->value('name'),
                    // An applicant sees only their application until Dynamik approves it (DYN-CR-002).
                    'applicant' => $employerId === 0 && EmployerApplication::query()->where('user_id', $user->id)->exists(),
                ];
            },
            // The logged-in borrower's name, for the borrower portal menu. Nothing else: the
            // phone, NRC and money figures stay on the pages that need them.
            'borrowerUser' => function () use ($request): ?array {
                $user = $request->user('borrower');

                if (! $user instanceof User || ! $request->routeIs('borrower.*')) {
                    return null;
                }

                return ['name' => $user->name];
            },
            // The signed-in portal's idle limit, so the page can warn before SignOutWhenIdle
            // signs the person out (SECURITY.md item 2, PHASES.md P1-R3).
            'idle' => function () use ($request): ?array {
                $guard = SignOutWhenIdle::portal($request)[0] ?? null;

                if ($guard === null || $request->user($guard) === null) {
                    return null;
                }

                return [
                    'portal' => $guard,
                    'seconds' => SignOutWhenIdle::limitSeconds($guard),
                    'warningSeconds' => (int) config('identity.idle_warning_seconds'),
                ];
            },
        ];
    }
}
