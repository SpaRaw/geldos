<?php

declare(strict_types=1);

namespace App\Notifications;

use Override;

final class SharedAccountInvite extends InAppNotification
{
    public function __construct(
        private readonly int $sharedAccountId,
        private readonly string $name,
        private readonly string $invitedBy,
    ) {}

    #[Override]
    public function type(): string
    {
        return 'shared_account_invite';
    }

    /**
     * @return array{shared_account_id: int, name: string, by: string}
     */
    #[Override]
    public function toArray(object $notifiable): array
    {
        return ['shared_account_id' => $this->sharedAccountId, 'name' => $this->name, 'by' => $this->invitedBy];
    }
}
