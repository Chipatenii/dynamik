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
        // PHASES.md P1-C1: the employer confirms the employee before Dynamik does.
        public int $employerId,
        public string $employeeNumber,
    ) {}

    /**
     * @return array{name: string, nrc: string, nrc_hash: string, phone: string, password_hash: string, employer_id: int, employee_number: string}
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
        ];
    }

    /**
     * @param  array{name: string, nrc: string, nrc_hash: string, phone: string, password_hash: string, employer_id: int, employee_number: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['name'], $data['nrc'], $data['nrc_hash'], $data['phone'], $data['password_hash'], $data['employer_id'], $data['employee_number']);
    }
}
