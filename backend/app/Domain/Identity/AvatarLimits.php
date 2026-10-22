<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * AUTH-04 / Requirements §8 assumption 8: JPG, PNG or WebP, at most 5 MB, scaled down on the server.
 */
final readonly class AvatarLimits
{
    /**
     * Largest accepted upload, in kilobytes (the unit of Laravel's `max` rule for files): 5 MB.
     */
    public const int MAX_UPLOAD_KILOBYTES = 5_120;

    /**
     * Largest accepted source edge in pixels. Bounds the memory needed to decode the image.
     */
    public const int MAX_SOURCE_EDGE_PIXELS = 8_000;

    /**
     * Edge of the stored square image in pixels.
     */
    public const int OUTPUT_EDGE_PIXELS = 256;

    /**
     * WebP quality (0 to 100) of the stored image.
     */
    public const int OUTPUT_QUALITY = 85;
}
