<?php

declare(strict_types=1);

namespace App\Domain\Employers\Support;

use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Data\SanitizedDocument;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Where an employer's signed MOU is kept (SYSTEM_DESIGN.md sections 4 and 6.6): on the
 * private disk under a random name, like KYC documents, and only ever served through a
 * signed staff link.
 */
final class SignedMou
{
    public static function disk(): Filesystem
    {
        return Storage::disk(Config::string('kyc.disk'));
    }

    public static function newPath(SanitizedDocument $document): string
    {
        return Config::string('employers.directory').'/'.bin2hex(random_bytes(20)).'.'.$document->extension;
    }

    /**
     * Writes the file and records it on the employer, which the caller saves. Call it
     * inside the caller's transaction, and delete the file if that transaction fails.
     */
    public static function store(Employer $employer, SanitizedDocument $document, string $path, User $uploadedBy): void
    {
        if (! self::disk()->put($path, $document->bytes)) {
            throw new RuntimeException('The signed MOU could not be saved.');
        }

        $employer->signed_mou_path = $path;
        $employer->signed_mou_mime_type = $document->mimeType;
        $employer->signed_mou_size_bytes = strlen($document->bytes);
        $employer->signed_mou_sha256 = hash('sha256', $document->bytes);
        $employer->signed_mou_uploaded_by = $uploadedBy->id;
        $employer->signed_mou_uploaded_at = now()->toImmutable();
    }
}
