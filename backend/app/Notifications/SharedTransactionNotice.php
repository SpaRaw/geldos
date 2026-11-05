<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * The params every notification about one shared transaction carries. `by` is the member who acted.
 */
final readonly class SharedTransactionNotice
{
    public function __construct(
        public int $sharedAccountId,
        public int $sharedTransactionId,
        public string $name,
        public string $by,
        public int $amountCents,
    ) {}

    /**
     * @return array{shared_account_id: int, shared_transaction_id: int, name: string, by: string, amount_cents: int}
     */
    public function toArray(): array
    {
        return [
            'shared_account_id' => $this->sharedAccountId,
            'shared_transaction_id' => $this->sharedTransactionId,
            'name' => $this->name,
            'by' => $this->by,
            'amount_cents' => $this->amountCents,
        ];
    }
}
