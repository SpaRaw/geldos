<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

/**
 * One member taking part in a split.
 *
 * `$value` is the share input: cents in absolute mode, basis points (100 % = 10000) in percent mode.
 * Equal mode ignores it.
 */
final readonly class SplitParticipant
{
    public function __construct(
        public int $userId,
        public int $value,
    ) {}

    public static function equalShare(int $userId): self
    {
        return new self($userId, 0);
    }
}
