<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\Portal;
use App\Domain\Identity\Mail\PortalPasswordLink;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use LogicException;

/**
 * Emails a staff or employer user a link to set their password (a new account) or reset
 * it. The link expires in 30 minutes and works once (config/auth.php). The email goes
 * straight out and is never queued, so the token never sits in a queue payload.
 */
final class SendPasswordLink
{
    public function handle(User $user, Portal $portal, bool $invitation): void
    {
        if ($user->email === null) {
            throw new LogicException('A staff or employer account always has an email address.');
        }

        Mail::to($user->email)->send(new PortalPasswordLink($user->name, self::url($user, $portal), $invitation, $portal));
    }

    /**
     * A fresh one-time link. Any older link for the account stops working.
     */
    public static function url(User $user, Portal $portal): string
    {
        $broker = Password::broker($portal->providerName());

        if (! $broker instanceof PasswordBroker) {
            throw new LogicException('The password broker is not configured.');
        }

        return $portal->route('password.reset', ['token' => $broker->createToken($user), 'email' => $user->email]);
    }
}
