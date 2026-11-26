<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Mail\StaffPasswordLink;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use LogicException;

/**
 * Emails a staff member a link to set their password (a new account) or reset it. The
 * link expires in 30 minutes and works once (config/auth.php). The email goes straight
 * out and is never queued, so the token never sits in a queue payload.
 */
final class SendStaffPasswordLink
{
    public function handle(User $user, bool $invitation): void
    {
        if ($user->email === null) {
            throw new LogicException('A staff account always has an email address.');
        }

        $broker = Password::broker('staff');

        if (! $broker instanceof PasswordBroker) {
            throw new LogicException('The staff password broker is not configured.');
        }

        $url = route('admin.password.reset', ['token' => $broker->createToken($user), 'email' => $user->email]);

        Mail::to($user->email)->send(new StaffPasswordLink($user->name, $url, $invitation));
    }
}
