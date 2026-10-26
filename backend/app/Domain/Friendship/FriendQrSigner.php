<?php

declare(strict_types=1);

namespace App\Domain\Friendship;

use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

/**
 * Signs the short-lived code that only the in-app QR carries.
 *
 * The code is an HMAC over (owner id, friend token, expiry). Regenerating the token changes the signed
 * input, so every open code dies with the old token. The key is derived from the app key for this one purpose.
 */
final readonly class FriendQrSigner
{
    /**
     * How long a code stays valid, in seconds.
     */
    public const int TTL_SECONDS = 300;

    /**
     * Regex source without delimiters for the code in a request.
     */
    public const string CODE_PATTERN = '[0-9a-f]{64}';

    private const string PURPOSE = 'geldos:friend-qr-code';

    private function __construct(#[SensitiveParameter] private string $key) {}

    /**
     * Keeps the key out of `print_r` and `var_dump`.
     *
     * @return array{key: string}
     */
    public function __debugInfo(): array
    {
        return ['key' => '[hidden]'];
    }

    /**
     * The key must not end up in a cache, queue payload or session.
     *
     * @return never-returns
     */
    public function __serialize(): array
    {
        throw new LogicException('The friend QR signer holds a secret key and cannot be serialized.');
    }

    public static function fromAppKey(#[SensitiveParameter] string $appKey): self
    {
        if ($appKey === '') {
            throw new InvalidArgumentException('The friend QR signer needs the app key.');
        }

        return new self(hash_hmac('sha256', self::PURPOSE, $appKey, true));
    }

    /**
     * @param int $expiresAt unix timestamp
     *
     * @return non-empty-string 64 lowercase hex characters
     */
    public function sign(int $ownerId, FriendToken $token, int $expiresAt): string
    {
        return hash_hmac('sha256', $ownerId . '|' . $token->value . '|' . $expiresAt, $this->key);
    }

    /**
     * Compares in constant time. It does not check the expiry: the caller owns the clock.
     */
    public function verify(int $ownerId, FriendToken $token, int $expiresAt, #[SensitiveParameter] string $code): bool
    {
        return hash_equals($this->sign($ownerId, $token, $expiresAt), $code);
    }
}
