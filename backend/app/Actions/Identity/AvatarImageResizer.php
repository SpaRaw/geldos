<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\AvatarLimits;
use App\Domain\Identity\Exceptions\UnreadableAvatarImage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ExceptionInterface;
use Intervention\Image\Interfaces\ImageManagerInterface;

/**
 * Turns an uploaded image into the one format the server is willing to store and serve: a square WebP.
 *
 * The upload is fully decoded and a new file is encoded from the pixels only. Nothing of the original survives:
 * not EXIF (GPS position, camera), not comments, not trailing bytes, not a payload hidden in a polyglot file.
 */
final readonly class AvatarImageResizer
{
    private ImageManagerInterface $images;

    public function __construct()
    {
        // No auto orientation: rotating while decoding works on the full-size bitmap and holds up to three copies of
        // it in memory. resize() orients after the crop instead, on the small square. Only the first frame of an
        // animation is used.
        $this->images = ImageManager::usingDriver(Driver::class, autoOrientation: false, decodeAnimation: false, strip: true);
    }

    /**
     * @throws UnreadableAvatarImage when the bytes are not a decodable image
     *
     * @return string WebP bytes, AvatarLimits::OUTPUT_EDGE_PIXELS pixels wide and high
     */
    public function resize(string $image): string
    {
        $edge = AvatarLimits::OUTPUT_EDGE_PIXELS;

        try {
            return $this->images->decodeBinary($image)
                ->cover($edge, $edge)
                // A centred square crop commutes with rotate and flip, so the result equals orient-then-crop.
                // Phone photos stay upright after the metadata is gone.
                ->orient()
                ->encode(new WebpEncoder(quality: AvatarLimits::OUTPUT_QUALITY))
                ->toString();
        } catch (ExceptionInterface $exception) {
            throw UnreadableAvatarImage::create($exception);
        }
    }
}
