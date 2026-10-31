<?php

declare(strict_types=1);

namespace App\Notifications;

use Override;

final class SettlementCalculated extends InAppNotification
{
    public function __construct(
        private readonly int $sharedAccountId,
        private readonly string $name,
    ) {}

    #[Override]
    public function type(): string
    {
        return 'settlement_calculated';
    }

    /**
     * @return array{shared_account_id: int, name: string}
     */
    #[Override]
    public function toArray(object $notifiable): array
    {
        return [
            'shared_account_id' => $this->sharedAccountId,
            'name' => $this->name,
        ];
    }
}
