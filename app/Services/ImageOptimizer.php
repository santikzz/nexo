<?php

namespace App\Services;

use GdImage;

/**
 * Resizes uploaded images and re-encodes them to webp with GD. Only the pixels
 * survive the decode and re-encode, so exif, gps and anything smuggled next to
 * them (a jpeg/php polyglot) never reach the disk. Callers always name the
 * stored file .webp, never after the client file name.
 */
class ImageOptimizer
{
    public const MAX_KB = 5120;

    public const MAX_SIDE = 6000;

    private const QUALITY = 80;

    // one rule set for every image upload endpoint. mimes sniffs the file
    // contents, the client extension and content type are never trusted.
    public static function rules(): array
    {
        return [
            'image',
            'mimes:jpg,jpeg,png,webp,gif',
            'max:'.self::MAX_KB,
            'dimensions:max_width='.self::MAX_SIDE.',max_height='.self::MAX_SIDE,
        ];
    }

    /**
     * cover crops the center to the exact aspect of the box, fit keeps the whole
     * image inside it. Both only shrink: a small image is never upscaled. Returns
     * null when the file is not a jpeg, png, webp or gif that GD can decode. A gif
     * keeps its first frame only.
     *
     * @param  'cover'|'fit'  $mode
     */
    public static function toWebp(string $path, string $mode, int $width, int $height): ?string
    {
        $source = self::decode($path);

        if (! $source) {
            return null;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        [$cropWidth, $cropHeight] = [$sourceWidth, $sourceHeight];

        if ($mode === 'cover') {
            $ratio = $width / $height;
            [$cropWidth, $cropHeight] = $sourceWidth / $sourceHeight > $ratio
                ? [max(1, (int) round($sourceHeight * $ratio)), $sourceHeight]
                : [$sourceWidth, max(1, (int) round($sourceWidth / $ratio))];
        }

        $scale = min(1, $width / $cropWidth, $height / $cropHeight);
        $targetWidth = max(1, (int) round($cropWidth * $scale));
        $targetHeight = max(1, (int) round($cropHeight * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled(
            $canvas, $source,
            0, 0, intdiv($sourceWidth - $cropWidth, 2), intdiv($sourceHeight - $cropHeight, 2),
            $targetWidth, $targetHeight, $cropWidth, $cropHeight,
        );

        ob_start();
        imagewebp($canvas, null, self::QUALITY);

        return ob_get_clean() ?: null;
    }

    // the header check runs before the decode: a bitmap costs about four bytes a
    // pixel, so a tiny file that claims 50000x50000 never gets decoded.
    private static function decode(string $path): ?GdImage
    {
        $info = @getimagesize($path);

        if (! $info || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            return null;
        }

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            default => false,
        };

        if (! $image) {
            return null;
        }

        // gif and 8-bit png decode to a palette image, which resamples badly
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $info[2] === IMAGETYPE_JPEG ? self::orient($image, $path) : $image;
    }

    // phones store photos sideways plus an exif flag, and GD ignores the flag.
    // ponytail: mirrored orientations (2, 4, 5, 7) stay as stored, add flips if selfies come out mirrored.
    private static function orient(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $angle = match (@exif_read_data($path)['Orientation'] ?? 1) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }
}
