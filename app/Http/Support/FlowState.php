<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;

/**
 * Keeps a multi-step flow's state in the session, encrypted on its own, so an NRC or
 * password hash is never readable in the sessions table even if session encryption
 * is turned off.
 */
final class FlowState
{
    public static function put(Session $session, string $key, object $state): void
    {
        $session->put($key, Crypt::encrypt($state));
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    public static function get(Session $session, string $key, string $class): ?object
    {
        $payload = $session->get($key);

        if (! is_string($payload)) {
            return null;
        }

        try {
            $state = Crypt::decrypt($payload);
        } catch (DecryptException) {
            return null;
        }

        return $state instanceof $class ? $state : null;
    }

    public static function forget(Session $session, string $key): void
    {
        $session->forget($key);
    }
}
