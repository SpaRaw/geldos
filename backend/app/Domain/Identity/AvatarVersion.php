<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * Short token that changes whenever a user's avatar file changes. It is used as cache buster in the avatar URL and
 * as ETag. Every upload gets a new random file name, so the name identifies one immutable image.
 */
final readonly class AvatarVersion
{
    private const int LENGTH = 12;

    public static function of(string $storagePath): string
    {
        return mb_substr(hash('sha256', $storagePath), 0, self::LENGTH);
    }
}
