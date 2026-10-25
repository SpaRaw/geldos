<?php

declare(strict_types=1);

namespace App\Domain\Friendship;

use InvalidArgumentException;

/**
 * Unordered pair of two different users, stored as (low, high) so a friendship has exactly one row.
 */
final readonly class FriendPair
{
    private function __construct(
        public int $lowId,
        public int $highId,
    ) {}

    public static function of(int $firstId, int $secondId): self
    {
        if ($firstId === $secondId) {
            throw new InvalidArgumentException('A user cannot be friends with themselves.');
        }

        return new self(min($firstId, $secondId), max($firstId, $secondId));
    }
}
