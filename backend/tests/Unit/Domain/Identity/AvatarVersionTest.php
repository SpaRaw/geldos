<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Identity;

use App\Domain\Identity\AvatarVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AvatarVersion::class)]
final class AvatarVersionTest extends TestCase
{
    public function test_the_version_is_a_short_stable_hex_token(): void
    {
        $version = AvatarVersion::of('avatars/1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed.webp');

        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $version);
        self::assertSame($version, AvatarVersion::of('avatars/1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed.webp'));
    }

    public function test_a_different_file_gets_a_different_version(): void
    {
        self::assertNotSame(
            AvatarVersion::of('avatars/1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed.webp'),
            AvatarVersion::of('avatars/9f1c0e0a-52a4-4b43-a2a2-6e2f4e4ac9d1.webp'),
        );
    }
}
