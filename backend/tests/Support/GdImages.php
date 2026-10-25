<?php

declare(strict_types=1);

namespace Tests\Support;

use GdImage;
use PHPUnit\Framework\Assert;

/**
 * Builds small real images with GD, so tests do not depend on binary fixtures.
 */
final class GdImages
{
    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    public static function blank(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        Assert::assertNotFalse($image);

        return $image;
    }

    /**
     * Left half in one colour, right half in another, both as 0xRRGGBB.
     *
     * @param positive-int $width
     * @param positive-int $height
     */
    public static function split(int $width, int $height, int $leftRgb, int $rightRgb): GdImage
    {
        $image = self::blank($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, $leftRgb);
        imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, $rightRgb);

        return $image;
    }

    /**
     * @param callable(GdImage): mixed $encoder one of imagejpeg(...), imagepng(...), imagewebp(...), imagegif(...)
     */
    public static function encode(GdImage $image, callable $encoder): string
    {
        ob_start();
        $encoder($image);
        $bytes = ob_get_clean();

        Assert::assertIsString($bytes);

        return $bytes;
    }
}
