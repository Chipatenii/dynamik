<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

use App\Domain\Identity\Models\User;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * The two portals whose users log in with email, password and an authenticator app
 * (SECURITY.md item 2): staff under /admin and employer users under /employer. Each has
 * its own guard, user provider and password link broker (CLAUDE.md section 6, rule 1).
 */
enum Portal: string
{
    case Staff = 'staff';
    case Employer = 'employer';

    public static function fromRequest(Request $request): self
    {
        return $request->is('employer', 'employer/*') ? self::Employer : self::Staff;
    }

    public function guard(): string
    {
        return $this->value;
    }

    // The user provider and the password link broker share this name (config/auth.php).
    public function providerName(): string
    {
        return match ($this) {
            self::Staff => 'staff',
            self::Employer => 'employers',
        };
    }

    public function userType(): UserType
    {
        return match ($this) {
            self::Staff => UserType::Staff,
            self::Employer => UserType::Employer,
        };
    }

    // The URL prefix and route name prefix.
    public function prefix(): string
    {
        return match ($this) {
            self::Staff => 'admin',
            self::Employer => 'employer',
        };
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function route(string $name, array $parameters = []): string
    {
        return route($this->prefix().'.'.$name, $parameters);
    }

    // The lang file with this portal's wording: lang/en/admin.php or lang/en/employer.php.
    public function lang(string $key): string
    {
        return $this->prefix().'.'.$key;
    }

    public function provider(): UserProvider
    {
        return Auth::createUserProvider($this->providerName())
            ?? throw new LogicException("The {$this->providerName()} user provider is not configured.");
    }

    public function find(int $id): ?User
    {
        $user = $this->provider()->retrieveById($id);

        return $user instanceof User ? $user : null;
    }
}
