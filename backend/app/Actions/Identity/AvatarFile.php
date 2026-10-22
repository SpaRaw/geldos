<?php

declare(strict_types=1);

namespace App\Actions\Identity;

/**
 * The stored avatar image of a user: always WebP bytes, plus the token that identifies this version of it.
 */
final readonly class AvatarFile
{
    public function __construct(public string $contents, public string $version) {}
}
