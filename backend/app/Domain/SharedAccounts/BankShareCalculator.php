<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\InvalidSplit;

/**
 * Each member's share of the shared bank account over all closed books (GEM-27, GEM-31).
 *
 * The share is the sum, over the books the member belonged to, of the book's change divided by its members.
 * A book before the member joined adds 0. Each book is split with {@see EqualChangeSplitter}, so the
 * leftover cents go to the lowest user ids of that book and the shares add up to the sum of all changes.
 */
final readonly class BankShareCalculator
{
    public function __construct(private EqualChangeSplitter $splitter) {}

    /**
     * @param list<ClosedBook> $books
     *
     * @throws InvalidSplit when a book has no member or repeats one
     *
     * @return array<int, int> cents keyed by user id, ascending user id
     */
    public function calculate(array $books): array
    {
        $shares = [];

        foreach ($books as $book) {
            foreach ($this->splitter->split($book->changeCents, $book->memberIds) as $userId => $cents) {
                $shares[$userId] = ($shares[$userId] ?? 0) + $cents;
            }
        }

        ksort($shares);

        return $shares;
    }
}
