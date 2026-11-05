<?php

declare(strict_types=1);

namespace App\Notifications;

use Override;

/**
 * NOT-01, GEM-12: a member claimed an open entry as its payer.
 */
final class SharedTransactionClaimed extends InAppNotification
{
    public function __construct(private readonly SharedTransactionNotice $notice) {}

    #[Override]
    public function type(): string
    {
        return 'transaction_claimed';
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
