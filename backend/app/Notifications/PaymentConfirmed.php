<?php

declare(strict_types=1);

namespace App\Notifications;

use Override;

/**
 * NOT-01, GEM-06: the recipient confirmed a settlement payment. The payer hears that it counts now.
 */
final class PaymentConfirmed extends InAppNotification
{
    public function __construct(
        private readonly int $sharedAccountId,
        private readonly int $cents,
        private readonly string $by,
    ) {}

    #[Override]
    public function type(): string
    {
        return 'payment_confirmed';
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
