<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

/**
 * Outcome of the top-up settlement of one book.
 */
final readonly class TopUpResult
{
    /**
     * @param array<int, int> $saldoCents user id => saldo, sums to 0
     * @param array<int, int> $topUpCents user id => amount the member pays in, never negative
     * @param int $accountChangeCents change of the shared bank account in the book, before top-ups
     */
    public function __construct(
        public array $saldoCents,
        public array $topUpCents,
        public int $accountChangeCents,
    ) {}

    /**
     * The change of the shared bank account including the top-ups. Input for {@see BankShareCalculator}.
     */
    public function changeWithTopUpsCents(): int
    {
        return $this->accountChangeCents + array_sum($this->topUpCents);
    }
}
