<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Identity\Actions\SendStaffPasswordLink;
use App\Domain\Identity\Actions\SetStaffPassword;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\StaffAccounts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ForgotPasswordRequest;
use App\Http\Requests\Admin\ResetPasswordRequest;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Staff set or reset their password from an emailed link (SECURITY.md item 2). The
 * answer is the same whether or not the address has an account.
 */
final class PasswordResetController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('admin/forgot-password');
    }

    public function store(ForgotPasswordRequest $request, SendStaffPasswordLink $sendLink): RedirectResponse
    {
        $user = StaffAccounts::provider()->retrieveByCredentials(['email' => $request->email()]);

        if ($user instanceof User && $user->is_active) {
            try {
                $sendLink->handle($user, invitation: false);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return back()->with('status', Text::get('admin.reset_link_sent'));
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('admin/reset-password', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
            'passwordMinLength' => Config::integer('identity.password_min_length'),
        ]);
    }

    public function update(ResetPasswordRequest $request, SetStaffPassword $setPassword): RedirectResponse
    {
        $status = Password::broker('staff')->reset(
            [
                'email' => strtolower($request->string('email')->toString()),
                'password' => $request->string('password')->toString(),
                'token' => $request->string('token')->toString(),
            ],
            static function (User $user, string $password) use ($setPassword): void {
                $setPassword->handle($user, $password);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['password' => Text::get('admin.link_invalid')]);
        }

        return redirect()->route('admin.login')->with('status', Text::get('admin.password_changed'));
    }
}
