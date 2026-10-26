<?php

declare(strict_types=1);

namespace App\Notifications;

use Override;

final class FriendRequestReceived extends InAppNotification
{
    public function __construct(private readonly int $requesterId, private readonly string $requesterUsername) {}

    #[Override]
    public function type(): string
    {
        return 'friend_request';
    }

    /**
     * @return array{user_id: int, username: string}
     */
    #[Override]
    public function toArray(object $notifiable): array
    {
        return ['user_id' => $this->requesterId, 'username' => $this->requesterUsername];
    }
}
