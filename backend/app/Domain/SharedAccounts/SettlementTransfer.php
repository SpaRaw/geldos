<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use InvalidArgumentException;

/**
 * One payment, made outside the app, that moves `cents` from the debtor to the creditor.
 */
final readonly class SettlementTransfer
{
    public function __construct(
        public int $fromUserId,
        public int $toUserId,
        public int $cents,
    ) {
        if ($cents <= 0) {
            throw new InvalidArgumentException("A settlement transfer must move a positive amount, got {$cents} cents.");
        }
    }
}
