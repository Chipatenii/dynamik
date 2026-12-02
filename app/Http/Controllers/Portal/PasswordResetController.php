<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Domain\Identity\Actions\SendPasswordLink;
use App\Domain\Identity\Actions\SetPortalPassword;
use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\ForgotPasswordRequest;
use App\Http\Requests\Portal\ResetPasswordRequest;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Staff and employer users set or reset their password from an emailed link
 * (SECURITY.md item 2). The answer is the same whether or not the address has an account.
 */
final class PasswordResetController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('portal/forgot-password', ['portal' => Portal::fromRequest($request)->value]);
    }

    public function store(ForgotPasswordRequest $request, SendPasswordLink $sendLink): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $user = $portal->provider()->retrieveByCredentials(['email' => $request->email()]);

        if ($user instanceof User && $user->is_active) {
            try {
                $sendLink->handle($user, $portal, invitation: false);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return back()->with('status', Text::get($portal->lang('reset_link_sent')));
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('portal/reset-password', [
            'portal' => Portal::fromRequest($request)->value,
            'token' => $token,
            'email' => $request->string('email')->toString(),
            'passwordMinLength' => Config::integer('identity.password_min_length'),
        ]);
    }

    public function update(ResetPasswordRequest $request, SetPortalPassword $setPassword): RedirectResponse
    {
        $portal = Portal::fromRequest($request);
        $status = Password::broker($portal->providerName())->reset(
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
            return back()->withErrors(['password' => Text::get($portal->lang('link_invalid'))]);
        }

        return redirect($portal->route('login'))->with('status', Text::get($portal->lang('password_changed')));
    }
}
