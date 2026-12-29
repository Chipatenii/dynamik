<?php

declare(strict_types=1);

namespace App\Domain\Applications\Support;

use App\Domain\Applications\Models\AdvanceDocument;
use App\Domain\Kyc\Data\SanitizedDocument;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Where application files are kept (SYSTEM_DESIGN.md sections 6.8 and 8): on the private disk
 * under a random name, and only ever served through a signed link.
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
     * Sends the file as a download, never shown inline (SECURITY.md item 6). The controller
     * checks who is asking first.
     */
    public static function download(AdvanceDocument $document): StreamedResponse
    {
        $disk = Storage::disk(Config::string('kyc.disk'));

        abort_unless($disk->exists($document->path), 404);

        $number = self::numbers(AdvanceDocument::query()->where('advance_id', $document->advance_id)->orderBy('id')->get(['id', 'type']))[$document->id] ?? null;
        $name = implode('-', array_filter([$document->type->fileName(), $document->advance_id, $number]));

        return $disk->download($document->path, "{$name}.".pathinfo($document->path, PATHINFO_EXTENSION), [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Payslip 1, payslip 2. A type with one file needs no number.
     *
     * @param  Collection<int, AdvanceDocument>  $documents  One application's files, oldest first.
     * @return array<int, int|null> By document id.
     */
    public static function numbers(Collection $documents): array
    {
        $numbers = [];

        foreach ($documents->groupBy(static fn (AdvanceDocument $document): string => $document->type->value) as $ofType) {
            foreach ($ofType->values() as $index => $document) {
                $numbers[$document->id] = $ofType->count() === 1 ? null : $index + 1;
            }
        }

        return $numbers;
    }
}
