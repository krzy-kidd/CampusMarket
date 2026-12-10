<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class UploadedImageGuard
{
    public const MAX_SIDE_PIXELS = 8192;

    public const MAX_PIXELS = 16000000;

    /**
     * Rejects image uploads whose decoded size could exhaust memory when a
     * viewer renders them (pixel/decompression guard, mirroring the limits
     * enforced for listing photos). Non-image uploads such as PDFs pass.
     */
    public static function ensureWithinPixelLimits(UploadedFile $file, string $field): void
    {
        $imageInfo = @getimagesize($file->getPathname());

        if ($imageInfo === false) {
            if (str_starts_with((string) $file->getMimeType(), 'image/')) {
                throw ValidationException::withMessages([
                    $field => ['The uploaded file must be a valid image.'],
                ]);
            }

            return;
        }

        if ($imageInfo[0] < 1 || $imageInfo[1] < 1
            || $imageInfo[0] > self::MAX_SIDE_PIXELS || $imageInfo[1] > self::MAX_SIDE_PIXELS
            || ($imageInfo[0] * $imageInfo[1]) > self::MAX_PIXELS) {
            throw ValidationException::withMessages([
                $field => ['The uploaded image must be no larger than 8192 pixels per side or 16 megapixels.'],
            ]);
        }
    }
}
