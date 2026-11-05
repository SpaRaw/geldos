<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

/**
 * Who is ahead and who is behind in a shared account (GEM-05), plus the transfers that settle it.
 */
final readonly class SharedAccountBalances
{
    /**
     * @param array<int, int> $netCents user id => net balance in cents, positive means the member is owed money
     * @param list<SettlementTransfer> $debts
     * @param int $openEntryCount entries whose payer is still open; they are not part of the nets (GEM-11)
     */
    public function __construct(
        public array $netCents,
        public array $debts,
        public int $openEntryCount,
    ) {}
}
