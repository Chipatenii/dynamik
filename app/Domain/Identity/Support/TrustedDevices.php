<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Remembers a device after an SMS code check, so the borrower is asked again only on a
 * new device (SYSTEM_DESIGN.md section 8). The cookie is encrypted like every cookie,
 * and its check changes with the password, so a password reset forgets every device.
 */
final class TrustedDevices
{
    public const COOKIE = 'dynamik_device';

    public function cookieFor(User $user): SymfonyCookie
    {
        $value = (string) json_encode(['user' => $user->getKey(), 'check' => $this->check($user)]);
        $minutes = Config::integer('identity.trusted_device_days') * 24 * 60;

        return Cookie::make(self::COOKIE, $value, $minutes, '/', null, null, true, false, 'lax');
    }

    public function trusts(Request $request, User $user): bool
    {
        $value = $request->cookie(self::COOKIE);

        if (! is_string($value)) {
            return false;
        }

        $data = json_decode($value, true);

        if (! is_array($data) || ($data['user'] ?? null) !== $user->getKey() || ! is_string($data['check'] ?? null)) {
            return false;
        }

        return hash_equals($this->check($user), $data['check']);
    }

    private function check(User $user): string
    {
        return hash_hmac('sha256', $user->getKey().'|'.$user->getAuthPassword(), Config::string('app.key'));
    }
}
