<?php

declare(strict_types=1);

namespace App\Domain\Friendship;

use SensitiveParameter;

/**
 * What the in-app QR encodes: the friend token plus a short-lived signed code that makes a scan instant.
 */
final readonly class FriendQrCode
{
    /**
     * @param int $expiresAt unix timestamp
     */
    public function __construct(
        public FriendToken $token,
        public int $expiresAt,
        #[SensitiveParameter]
        public string $code,
    ) {}
}
