<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Notifications\InAppNotification;
use Override;

final class FriendRequestedNotification extends InAppNotification
{
    public function __construct(private readonly string $from) {}

    #[Override]
    public function type(): string
    {
        return 'friend_request';
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function toArray(object $notifiable): array
    {
        return ['from' => $this->from];
    }
}
