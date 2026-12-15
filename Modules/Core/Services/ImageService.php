<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\File;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;

class ImageService
{
    /** The most pixels reencode() decodes: 6000 × 6000. */
    public const MAX_PIXELS = 36_000_000;

    /**
     * Imagick where it is installed, GD everywhere else.
     */
    protected static function manager(): ImageManagerInterface
    {
        return ImageManager::usingDriver(extension_loaded('imagick') ? ImagickDriver::class : GdDriver::class);
    }

    /**
     * A new file decoded from $path and encoded again as $format (jpg, png or webp): no metadata
     * (EXIF, GPS, camera) survives, the orientation is applied, the longest side is at most $maxSide.
     * Anything that is not really an image fails to decode and throws. Returns the new file's path.
     * With $square the image fills a $maxSide × $maxSide square instead, cropped from the centre (icons).
     */
    public static function reencode(string $path, string $format = 'jpg', int $maxSide = 2000, int $quality = 85, bool $square = false): string
    {
        $manager = ImageManager::usingDriver(extension_loaded('imagick') ? ImagickDriver::class : GdDriver::class, autoOrientation: true, decodeAnimation: false, strip: true);
        // Read from the header before decoding: a small file can claim a huge image (a "pixel bomb").
        $size = @getimagesize($path);

        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw new \RuntimeException($size === false ? 'not an image' : 'image too large');
        }

        // tempnam() creates the file it names: that one goes, the encoded image takes its name plus the extension.
        $base = tempnam(sys_get_temp_dir(), 'img');
        @unlink($base);
        $target = $base.'.'.$format;

        $image = $manager->decodePath($path);
        $square ? $image->cover($maxSide, $maxSide) : $image->scaleDown($maxSide, $maxSide);
        $image->save($target, quality: $quality);

        return $target;
    }

    /**
     * A $size × $size PNG of the image at $path, cropped from the centre, saved as $target. Round
     * means drawn round: transparent outside the circle (mail clients ignore border-radius), each
     * pixel of the edge as opaque as the part of it inside the circle (8 × 8 samples), so it is
     * smooth. GD only: the server has no Imagick.
     */
    public static function portrait(string $path, string $target, int $size, bool $round): void
    {
        $image = ImageManager::usingDriver(GdDriver::class)->decodePath($path)->cover($size, $size)->core()->native();

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $radius = $size / 2;

        for ($y = 0; $round && $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $distance = hypot($x + 0.5 - $radius, $y + 0.5 - $radius);

                if ($distance <= $radius - 1) {
                    continue;
                }

                $inside = 0;

                for ($i = 0; $distance < $radius + 1 && $i < 64; $i++) {
                    $inside += hypot($x + ($i % 8 + 0.5) / 8 - $radius, $y + (intdiv($i, 8) + 0.5) / 8 - $radius) <= $radius ? 1 : 0;
                }

                imagesetpixel($image, $x, $y, (imagecolorat($image, $x, $y) & 0xFFFFFF) | ((127 - (int) round($inside / 64 * 127)) << 24));
            }
        }

        File::ensureDirectoryExists(dirname($target));

        // Written aside first: two readers at once never get half an image.
        $temporary = tempnam(dirname($target), 'img');
        imagepng($image, $temporary, 9);
        chmod($temporary, 0644);
        rename($temporary, $target);
    }

    public static function optimize(string $path, int $quality = 75): void
    {
        self::manager()->decodePath($path)->save($path, quality: $quality);
    }

    /**
     * Shrinks to fit the box, keeping the proportions. A smaller image is left as it is.
     */
    public static function resize(string $path, int $width = 800, int $height = 800): void
    {
        self::manager()->decodePath($path)->scaleDown($width, $height)->save($path);
    }
}
