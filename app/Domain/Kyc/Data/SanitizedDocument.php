<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Data;

final readonly class SanitizedDocument
{
    public function __construct(
        public string $bytes,
        public string $mimeType,
        public string $extension,
    ) {}
}
