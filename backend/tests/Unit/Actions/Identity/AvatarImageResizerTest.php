<?php

declare(strict_types=1);

namespace Tests\Unit\Actions\Identity;

use App\Actions\Identity\AvatarImageResizer;
use App\Domain\Identity\Exceptions\UnreadableAvatarImage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GdImages;
use Tests\TestCase;

/**
 * Extends the Laravel test case on purpose: GD reports undecodable input as a warning that the decoder suppresses
 * with `@`. The framework error handler honours that, while PHPUnit's own handler would fail the run.
 */
#[CoversClass(AvatarImageResizer::class)]
#[CoversClass(UnreadableAvatarImage::class)]
final class AvatarImageResizerTest extends TestCase
{
    private const int RED = 0xFF0000;

    private const int BLUE = 0x0000FF;

    /**
     * @return iterable<string, array{positive-int, positive-int}>
     */
    public static function sourceSizes(): iterable
    {
        yield 'landscape' => [600, 300];

        yield 'portrait' => [300, 600];

        yield 'square' => [256, 256];

        yield 'smaller than the target' => [40, 20];

        yield 'extreme panorama' => [4_000, 20];
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     *
     * @throws UnreadableAvatarImage
     */
    #[DataProvider('sourceSizes')]
    public function test_every_image_becomes_a_256_pixel_square_webp(int $width, int $height): void
    {
        $source = GdImages::encode(GdImages::split($width, $height, self::RED, self::BLUE), imagepng(...));

        $webp = new AvatarImageResizer()->resize($source);

        $info = getimagesizefromstring($webp);
        self::assertIsArray($info);
        self::assertSame([256, 256, 'image/webp'], [$info[0], $info[1], $info['mime']]);
        self::assertStringStartsWith('RIFF', $webp);
        self::assertSame('WEBP', mb_substr($webp, 8, 4, '8bit'));
    }

    /**
     * @throws UnreadableAvatarImage
     */
    public function test_jpeg_and_webp_sources_are_accepted(): void
    {
        $resizer = new AvatarImageResizer();
        $sources = [
            GdImages::encode(GdImages::split(100, 100, self::RED, self::BLUE), imagejpeg(...)),
            GdImages::encode(GdImages::split(100, 100, self::RED, self::BLUE), imagewebp(...)),
        ];

        foreach ($sources as $source) {
            $info = getimagesizefromstring($resizer->resize($source));
            self::assertIsArray($info);
            self::assertSame([256, 256], [$info[0], $info[1]]);
        }
    }

    /**
     * @throws UnreadableAvatarImage
     */
    public function test_the_image_is_cropped_to_cover_the_square_around_its_centre(): void
    {
        // 400x200: left half red, right half blue. Cropping the centre 200x200 keeps 100 px of each colour.
        $source = GdImages::encode(GdImages::split(400, 200, self::RED, self::BLUE), imagepng(...));

        $webp = new AvatarImageResizer()->resize($source);

        $left = $this->pixel($webp, 10, 128);
        $right = $this->pixel($webp, 245, 128);
        self::assertGreaterThan(200, $left['red']);
        self::assertLessThan(60, $left['blue']);
        self::assertGreaterThan(200, $right['blue']);
        self::assertLessThan(60, $right['red']);
    }

    /**
     * @throws UnreadableAvatarImage
     */
    public function test_the_exif_orientation_is_applied_before_the_metadata_is_dropped(): void
    {
        // Left red, right blue, flagged "rotate 90 degrees clockwise": displayed, red is on top and blue at the bottom.
        $jpeg = GdImages::encode(GdImages::split(200, 100, self::RED, self::BLUE), imagejpeg(...));

        $webp = new AvatarImageResizer()->resize($this->withExif($jpeg, orientation: 6, description: 'SECRET-LOCATION'));

        $top = $this->pixel($webp, 128, 10);
        $bottom = $this->pixel($webp, 128, 245);
        self::assertGreaterThan(200, $top['red']);
        self::assertGreaterThan(200, $bottom['blue']);
    }

    /**
     * @throws UnreadableAvatarImage
     */
    public function test_exif_and_comment_metadata_is_not_kept(): void
    {
        $jpeg = GdImages::encode(GdImages::split(64, 64, self::RED, self::RED), imagejpeg(...));
        $withMetadata = $this->withExif($jpeg, orientation: 1, description: 'SECRET-LOCATION');
        $withMetadata = mb_substr($withMetadata, 0, 2, '8bit')
            . "\xFF\xFE" . pack('n', 16) . 'SECRET-COMMENT'
            . mb_substr($withMetadata, 2, null, '8bit');
        self::assertStringContainsString('SECRET-LOCATION', $withMetadata);
        self::assertStringContainsString('SECRET-COMMENT', $withMetadata);

        $webp = new AvatarImageResizer()->resize($withMetadata);

        self::assertStringNotContainsString('SECRET', $webp);
        self::assertStringNotContainsString('EXIF', $webp);
        self::assertStringNotContainsString('Exif', $webp);
        self::assertStringNotContainsString('XMP', $webp);
    }

    /**
     * @throws UnreadableAvatarImage
     */
    public function test_transparent_pngs_stay_valid(): void
    {
        $image = GdImages::blank(64, 64);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $transparentRed = imagecolorallocatealpha($image, 255, 0, 0, 127);
        self::assertNotFalse($transparentRed);
        imagefill($image, 0, 0, $transparentRed);

        $webp = new AvatarImageResizer()->resize(GdImages::encode($image, imagepng(...)));

        $info = getimagesizefromstring($webp);
        self::assertIsArray($info);
        self::assertSame([256, 256], [$info[0], $info[1]]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableInput(): iterable
    {
        yield 'empty' => [''];

        yield 'text' => ['not an image'];

        yield 'html' => ['<html><script>alert(1)</script></html>'];

        yield 'php' => ['<?php echo 1;'];

        yield 'truncated png' => [mb_substr(GdImages::encode(GdImages::blank(64, 64), imagepng(...)), 0, 40, '8bit')];
    }

    /**
     * @throws UnreadableAvatarImage
     */
    #[DataProvider('unreadableInput')]
    public function test_input_that_is_not_a_decodable_image_is_rejected(string $bytes): void
    {
        $this->expectException(UnreadableAvatarImage::class);

        new AvatarImageResizer()->resize($bytes);
    }

    /**
     * Adds an EXIF block (little-endian TIFF with ImageDescription and Orientation) after the SOI marker.
     */
    private function withExif(string $jpeg, int $orientation, string $description): string
    {
        $description .= "\0";
        $tiff = 'II' . pack('v', 42) . pack('V', 8)
            . pack('v', 2)
            . pack('vvVV', 0x010E, 2, mb_strlen($description, '8bit'), 38)
            . pack('vvVv', 0x0112, 3, 1, $orientation) . "\0\0"
            . pack('V', 0)
            . $description;
        $payload = "Exif\0\0" . $tiff;

        return mb_substr($jpeg, 0, 2, '8bit')
            . "\xFF\xE1" . pack('n', mb_strlen($payload, '8bit') + 2) . $payload
            . mb_substr($jpeg, 2, null, '8bit');
    }

    /**
     * @return array{red: int, green: int, blue: int}
     */
    private function pixel(string $webp, int $x, int $y): array
    {
        $image = imagecreatefromstring($webp);
        self::assertNotFalse($image);
        $rgb = imagecolorat($image, $x, $y);
        self::assertIsInt($rgb);

        return ['red' => ($rgb >> 16) & 0xFF, 'green' => ($rgb >> 8) & 0xFF, 'blue' => $rgb & 0xFF];
    }
}
