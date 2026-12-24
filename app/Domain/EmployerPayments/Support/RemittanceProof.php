<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Support;

use App\Domain\EmployerPayments\Models\EmployerRemittance;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Data\SanitizedDocument;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Where proofs of payment are kept (PHASES.md P2-E3): on the private disk under a random
 * name, like KYC documents, and only ever served through a signed staff link.
 */
final class RemittanceProof
{
    public static function disk(): Filesystem
    {
        return Storage::disk(Config::string('kyc.disk'));
    }

    public static function newPath(SanitizedDocument $document): string
    {
        return Config::string('advances.remittance_directory').'/'.bin2hex(random_bytes(20)).'.'.$document->extension;
    }

    /**
     * Writes the file and sets it on the payment, which the caller saves.
     */
    public static function store(EmployerRemittance $remittance, SanitizedDocument $document, string $path, User $uploadedBy): void
    {
        if (! self::disk()->put($path, $document->bytes)) {
            throw new RuntimeException('The proof of payment could not be saved.');
        }

        $remittance->proof_path = $path;
        $remittance->proof_mime_type = $document->mimeType;
        $remittance->proof_size_bytes = strlen($document->bytes);
        $remittance->proof_sha256 = hash('sha256', $document->bytes);
        $remittance->uploaded_by = $uploadedBy->id;
        $remittance->uploaded_at = now()->toImmutable();
    }
}
