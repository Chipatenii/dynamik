<?php

declare(strict_types=1);

namespace App\Domain\Identity\Otp;

use App\Domain\Identity\Enums\OtpPurpose;

/**
 * One SMS code request. The code itself is never kept, only a keyed hash of it.
 */
final readonly class OtpChallenge
{
    public function __construct(
        public string $id,
        public OtpPurpose $purpose,
        public string $phone,
        public ?int $userId,
        // False when the number has no account during a password reset, so the page
        // behaves the same but no SMS goes out.
        public bool $deliver,
        public ?string $codeHash,
        public bool $sent,
        public int $expiresAt,
    ) {}

    public function withCodeHash(string $codeHash): self
    {
        return new self($this->id, $this->purpose, $this->phone, $this->userId, $this->deliver, $codeHash, false, $this->expiresAt);
    }

    public function asSent(): self
    {
        return new self($this->id, $this->purpose, $this->phone, $this->userId, $this->deliver, $this->codeHash, true, $this->expiresAt);
    }

    /**
     * @return array{id: string, purpose: string, phone: string, user_id: int|null, deliver: bool, code_hash: string|null, sent: bool, expires_at: int}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'purpose' => $this->purpose->value,
            'phone' => $this->phone,
            'user_id' => $this->userId,
            'deliver' => $this->deliver,
            'code_hash' => $this->codeHash,
            'sent' => $this->sent,
            'expires_at' => $this->expiresAt,
        ];
    }

    /**
     * @param  array{id: string, purpose: string, phone: string, user_id: int|null, deliver: bool, code_hash: string|null, sent: bool, expires_at: int}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'],
            OtpPurpose::from($data['purpose']),
            $data['phone'],
            $data['user_id'],
            $data['deliver'],
            $data['code_hash'],
            $data['sent'],
            $data['expires_at'],
        );
    }
}
