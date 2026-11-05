<?php

declare(strict_types=1);

namespace App\Notifications;

use Override;

/**
 * NOT-01, GEM-12: the claimer gave the claim back, so the entry is open again.
 */
final class SharedTransactionClaimReleased extends InAppNotification
{
    public function __construct(private readonly SharedTransactionNotice $notice) {}

    #[Override]
    public function type(): string
    {
        return 'claim_released';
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
