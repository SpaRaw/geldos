<?php

declare(strict_types=1);

namespace App\Domain\Friendship;

use InvalidArgumentException;
use LogicException;
use SensitiveParameter;

/**
 * Keyed hash of a friend token, used to find its owner without storing or comparing the token itself.
 *
 * The stored token is encrypted, so it cannot be searched. The HMAC is deterministic and can be: the
 * database only ever sees `hash(token)`. Its key is derived from the app key for this one purpose, so the
 * encryption key is never used as an HMAC key directly.
 */
final readonly class FriendTokenHasher
{
    private const string PURPOSE = 'geldos:friend-token-lookup';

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
        throw new LogicException('The friend token hasher holds a secret key and cannot be serialized.');
    }

    public static function fromAppKey(#[SensitiveParameter] string $appKey): self
    {
        if ($appKey === '') {
            throw new InvalidArgumentException('The friend token hasher needs the app key.');
        }

        return new self(hash_hmac('sha256', self::PURPOSE, $appKey, true));
    }

    /**
     * @return non-empty-string 64 lowercase hex characters
     */
    public function hash(FriendToken $token): string
    {
        return hash_hmac('sha256', $token->value, $this->key);
    }
}
