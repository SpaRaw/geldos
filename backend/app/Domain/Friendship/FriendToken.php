<?php

declare(strict_types=1);

namespace App\Domain\Friendship;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * Secret that identifies a user's friend link instead of their id.
 *
 * It is the unpadded base64url encoding of 32 random bytes, which is always 43 characters.
 */
final readonly class FriendToken
{
    /**
     * Regex source without delimiters, shared by route constraints.
     */
    public const string PATTERN = '[A-Za-z0-9_-]{43}';

    private const int BYTES = 32;

    public function __construct(#[SensitiveParameter] public string $value)
    {
        if (preg_match('/\A' . self::PATTERN . '\z/', $value) !== 1) {
            throw new InvalidArgumentException('A friend token is 43 base64url characters.');
        }
    }

    public static function generate(): self
    {
        return new self(mb_rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '='));
    }
}
