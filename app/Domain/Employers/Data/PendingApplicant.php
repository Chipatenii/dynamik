<?php

declare(strict_types=1);

namespace App\Domain\Employers\Data;

use App\Domain\Employers\Enums\ApplicantRole;

/**
 * Who is signing up to apply, kept in the session until a code confirms their
 * mobile number or email address.
 */
final readonly class PendingApplicant
{
    public function __construct(
        public string $name,
        public string $email,
        // E.164, such as +260970000001.
        public string $phone,
        public ApplicantRole $role,
    ) {}

    /**
     * @return array{name: string, email: string, phone: string, role: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'email' => $this->email, 'phone' => $this->phone, 'role' => $this->role->value];
    }
}
