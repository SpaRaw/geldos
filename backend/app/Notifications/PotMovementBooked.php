<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\SharedAccounts\PotMovementKind;
use Override;

/**
 * NOT-01: another member moved money into or out of the shared pot. The private account stays with its owner.
 */
final class PotMovementBooked extends InAppNotification
{
    public function __construct(
        private readonly int $sharedAccountId,
        private readonly string $name,
        private readonly string $by,
        private readonly int $amountCents,
        private readonly PotMovementKind $kind,
    ) {}

    #[Override]
    public function type(): string
    {
        return 'pot_' . $this->kind->value;
    }

    /**
     * @return array{shared_account_id: int, name: string, by: string, amount_cents: int, kind: string}
     */
    #[Override]
    public function toArray(object $notifiable): array
    {
        return [
            'shared_account_id' => $this->sharedAccountId,
            'name' => $this->name,
            'by' => $this->by,
            'amount_cents' => $this->amountCents,
            'kind' => $this->kind->value,
        ];
    }
}
