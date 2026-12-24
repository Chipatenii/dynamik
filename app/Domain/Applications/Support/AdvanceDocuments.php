<?php

declare(strict_types=1);

namespace App\Domain\Applications\Support;

use App\Domain\Applications\Enums\AdvanceDocument;
use App\Domain\Kyc\Data\SanitizedDocument;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

/**
 * Where payslips and pre-approval forms are kept (SYSTEM_DESIGN.md sections 6.8 and 8): on
 * the private disk under a random name, and only ever served through a signed link.
 */
final class AdvanceDocuments
{
    public static function disk(): Filesystem
    {
        return Storage::disk(Config::string('kyc.disk'));
    }

    public static function newPath(SanitizedDocument $document): string
    {
        return Config::string('advances.documents_directory').'/'.bin2hex(random_bytes(20)).'.'.$document->extension;
    }

    /**
     * The columns that record a stored file.
     *
     * @return array<string, string|int>
     */
    public static function columns(AdvanceDocument $type, SanitizedDocument $document, string $path): array
    {
        return [
            "{$type->value}_path" => $path,
            "{$type->value}_mime_type" => $document->mimeType,
            "{$type->value}_size_bytes" => strlen($document->bytes),
            "{$type->value}_sha256" => hash('sha256', $document->bytes),
        ];
    }
}
