<?php

declare(strict_types=1);

namespace App\Domain\Identity\Data;

/**
 * A sign-up waiting for its code. The account is created only after the email address is
 * confirmed, or the mobile number while email codes are switched off. The password is already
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
        // PHASES.md P1-C1: the employer confirms the employee before Dynamik does.
        public int $employerId,
        public string $employeeNumber,
        // PHASES.md P1-R5. Null while email codes are switched off.
        public ?string $email = null,
    ) {}

    /**
     * @return array{name: string, nrc: string, nrc_hash: string, phone: string, password_hash: string, employer_id: int, employee_number: string, email: string|null}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'nrc' => $this->nrc,
            'nrc_hash' => $this->nrcHash,
            'phone' => $this->phone,
            'password_hash' => $this->passwordHash,
            'employer_id' => $this->employerId,
            'employee_number' => $this->employeeNumber,
            'email' => $this->email,
        ];
    }

    /**
     * @param  array{name: string, nrc: string, nrc_hash: string, phone: string, password_hash: string, employer_id: int, employee_number: string, email: string|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['name'], $data['nrc'], $data['nrc_hash'], $data['phone'], $data['password_hash'], $data['employer_id'], $data['employee_number'], $data['email']);
    }
}
