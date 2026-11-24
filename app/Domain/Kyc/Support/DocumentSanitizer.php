<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Support;

use App\Domain\Kyc\Data\SanitizedDocument;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;

/**
 * Prepares an upload for storage (CLAUDE.md section 6, rule 15). The type comes from the
 * file's content, never its name. Images are decoded and written out again, which drops
 * hidden data such as GPS location and anything smuggled after the picture. PDFs must
 * start with a PDF header.
 */
final class DocumentSanitizer
{
    private const JPEG_QUALITY = 85;

    private const PNG_COMPRESSION = 6;

    /**
     * @throws UnreadableDocument
     */
    public function sanitize(UploadedFile $file): SanitizedDocument
    {
        $path = $file->getRealPath();

        if ($path === false) {
            throw UnreadableDocument::unreadable();
        }

        return match ($file->getMimeType()) {
            'application/pdf' => $this->pdf($path),
            'image/jpeg' => $this->image($path, IMAGETYPE_JPEG),
            'image/png' => $this->image($path, IMAGETYPE_PNG),
            default => throw UnreadableDocument::unreadable(),
        };
    }

    private function pdf(string $path): SanitizedDocument
    {
        $bytes = file_get_contents($path);

        if ($bytes === false || ! str_starts_with($bytes, '%PDF-')) {
            throw UnreadableDocument::unreadable();
        }

        return new SanitizedDocument($bytes, 'application/pdf', 'pdf');
    }

    private function image(string $path, int $expectedType): SanitizedDocument
    {
        // Reads only the header, so the size is checked before any decoding.
        $info = @getimagesize($path);

        if ($info === false || $info[2] !== $expectedType || $info[0] < 1 || $info[1] < 1) {
            throw UnreadableDocument::unreadable();
        }

        if (Config::integer('kyc.image_max_megapixels') * 1_000_000 < $info[0] * $info[1]) {
            throw UnreadableDocument::tooLarge();
        }

        $image = $expectedType === IMAGETYPE_PNG ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);

        if ($image === false) {
            throw UnreadableDocument::unreadable();
        }

        if ($expectedType === IMAGETYPE_JPEG) {
            $image = $this->orient($image, $path);
        }

        $image = $this->shrink($image);

        return $expectedType === IMAGETYPE_PNG
            ? new SanitizedDocument($this->encode($image, IMAGETYPE_PNG), 'image/png', 'png')
            : new SanitizedDocument($this->encode($image, IMAGETYPE_JPEG), 'image/jpeg', 'jpg');
    }

    /**
     * Turns a phone photo the right way up, since writing it out again drops the
     * orientation tag that told viewers how to rotate it.
     */
    private function orient(GdImage $image, string $path): GdImage
    {
        $exif = @exif_read_data($path);
        $orientation = is_array($exif) && isset($exif['Orientation']) && is_int($exif['Orientation']) ? $exif['Orientation'] : 1;

        // imagerotate() turns anticlockwise, so -90 is a quarter turn clockwise.
        $steps = match ($orientation) {
            2 => [['flip', IMG_FLIP_HORIZONTAL]],
            3 => [['rotate', 180]],
            4 => [['flip', IMG_FLIP_VERTICAL]],
            5 => [['rotate', 90], ['flip', IMG_FLIP_VERTICAL]],
            6 => [['rotate', -90]],
            7 => [['rotate', -90], ['flip', IMG_FLIP_VERTICAL]],
            8 => [['rotate', 90]],
            default => [],
        };

        foreach ($steps as [$step, $value]) {
            if ($step === 'flip') {
                imageflip($image, $value);

                continue;
            }

            $rotated = imagerotate($image, $value, 0);

            if ($rotated === false) {
                throw UnreadableDocument::unreadable();
            }

            $image = $rotated;
        }

        return $image;
    }

    private function shrink(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);
        $limit = Config::integer('kyc.image_max_edge_pixels');

        if ($longest <= $limit) {
            return $image;
        }

        $scaled = imagescale($image, max(1, intdiv($width * $limit, $longest)), max(1, intdiv($height * $limit, $longest)), IMG_BICUBIC);

        if ($scaled === false) {
            throw UnreadableDocument::unreadable();
        }

        return $scaled;
    }

    private function encode(GdImage $image, int $type): string
    {
        ob_start();

        if ($type === IMAGETYPE_PNG) {
            imagesavealpha($image, true);
            $written = imagepng($image, null, self::PNG_COMPRESSION);
        } else {
            $written = imagejpeg($image, null, self::JPEG_QUALITY);
        }

        $bytes = ob_get_clean();

        if (! $written || ! is_string($bytes) || $bytes === '') {
            throw UnreadableDocument::unreadable();
        }

        return $bytes;
    }
}
