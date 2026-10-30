<?php

declare(strict_types=1);

namespace App\Notifications;

use Override;

final class SharedTransactionAdded extends InAppNotification
{
    public function __construct(
        private readonly int $sharedAccountId,
        private readonly int $sharedTransactionId,
        private readonly string $name,
        private readonly string $createdBy,
        private readonly int $amountCents,
    ) {}

    #[Override]
    public function type(): string
    {
        return 'transaction_added';
    }

    /**
     * @return array{shared_account_id: int, shared_transaction_id: int, name: string, by: string, amount_cents: int}
     */
    #[Override]
    public function toArray(object $notifiable): array
    {
        return [
            'shared_account_id' => $this->sharedAccountId,
            'shared_transaction_id' => $this->sharedTransactionId,
            'name' => $this->name,
            'by' => $this->createdBy,
            'amount_cents' => $this->amountCents,
        ];
    }
}
