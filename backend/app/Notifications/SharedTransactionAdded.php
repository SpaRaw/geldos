<?php

declare(strict_types=1);

namespace App\Notifications;

use Override;

/**
 * NOT-01: a new shared transaction that concerns me.
 */
final class SharedTransactionAdded extends InAppNotification
{
    public function __construct(private readonly SharedTransactionNotice $notice) {}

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
        return $this->notice->toArray();
    }
}
