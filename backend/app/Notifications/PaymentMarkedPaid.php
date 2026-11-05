<?php

declare(strict_types=1);

namespace App\Notifications;

use Override;

/**
 * NOT-01, GEM-06: the payer says a settlement payment is sent. The recipient is asked to confirm it.
 */
final class PaymentMarkedPaid extends InAppNotification
{
    public function __construct(
        private readonly int $sharedAccountId,
        private readonly int $cents,
        private readonly string $by,
    ) {}

    #[Override]
    public function type(): string
    {
        return 'payment_marked_paid';
    }

    /**
     * @return array{shared_account_id: int, cents: int, by: string}
     */
    #[Override]
    public function toArray(object $notifiable): array
    {
        return ['shared_account_id' => $this->sharedAccountId, 'cents' => $this->cents, 'by' => $this->by];
    }
}
