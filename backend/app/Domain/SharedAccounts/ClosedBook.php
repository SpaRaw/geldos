<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

/**
 * A closed book as the bank share sees it.
 *
 * `$changeCents` is the change of the shared bank account including the top-ups, see
 * {@see TopUpResult::changeWithTopUpsCents()}. `$memberIds` are the members of that book.
 */
final readonly class ClosedBook
{
    /**
     * @param list<int> $memberIds
     */
    public function __construct(
        public int $changeCents,
        public array $memberIds,
    ) {}
}
