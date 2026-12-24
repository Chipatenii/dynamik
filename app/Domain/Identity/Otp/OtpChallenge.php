<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Identity\Enums\OtpPurpose;

/**
 * One code request, sent by SMS, by email or both. The code itself is never kept, only a
 * keyed hash of it.
 */
final readonly class OtpChallenge
{
    public function __construct(
        public string $id,
        public OtpPurpose $purpose,
        // Null when the code goes by email only.
        public ?string $phone,
        // Null when the code goes by SMS only.
        public ?string $email,
        public ?int $userId,
        // False when there is no account during a password reset, so the page behaves the
        // same but nothing goes out.
        public bool $deliver,
        public ?string $codeHash,
        public int $expiresAt,
    ) {}

    /**
     * @return array{id: string, purpose: string, phone: string|null, email: string|null, user_id: int|null, deliver: bool, code_hash: string|null, expires_at: int}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'purpose' => $this->purpose->value,
            'phone' => $this->phone,
            'email' => $this->email,
            'user_id' => $this->userId,
            'deliver' => $this->deliver,
            'code_hash' => $this->codeHash,
            'expires_at' => $this->expiresAt,
        ];
    }

    /**
     * @param  array{id: string, purpose: string, phone: string|null, email?: string|null, user_id: int|null, deliver: bool, code_hash: string|null, expires_at: int}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'],
            OtpPurpose::from($data['purpose']),
            $data['phone'],
            // Missing on a challenge made just before this change was deployed.
            $data['email'] ?? null,
            $data['user_id'],
            $data['deliver'],
            $data['code_hash'],
            $data['expires_at'],
        );
    }
}
