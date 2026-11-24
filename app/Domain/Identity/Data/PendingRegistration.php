<?php

declare(strict_types=1);

namespace App\Domain\Identity\Data;

/**
 * A sign-up waiting for its SMS code. The account is created only after the code is
 * confirmed, so nobody can hold a number they do not own. The password is already
 * hashed, and the whole thing is kept encrypted in the session.
 */
final readonly class PendingRegistration
{
    public function __construct(
        public string $name,
        public string $nrc,
        public string $nrcHash,
        public string $phone,
        public string $passwordHash,
    ) {}

    /**
     * @return array{name: string, nrc: string, nrc_hash: string, phone: string, password_hash: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'nrc' => $this->nrc,
            'nrc_hash' => $this->nrcHash,
            'phone' => $this->phone,
            'password_hash' => $this->passwordHash,
        ];
    }

    /**
     * @param  array{name: string, nrc: string, nrc_hash: string, phone: string, password_hash: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['name'], $data['nrc'], $data['nrc_hash'], $data['phone'], $data['password_hash']);
    }
}
