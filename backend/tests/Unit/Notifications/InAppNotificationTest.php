<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Models\User;
use App\Notifications\InAppNotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\FriendRequestedNotification;

#[CoversClass(InAppNotification::class)]
final class InAppNotificationTest extends TestCase
{
    public function test_it_delivers_through_the_database_channel_only(): void
    {
        $notification = new FriendRequestedNotification('anna');

        self::assertSame(['database'], $notification->via(new User()));
    }

    public function test_it_stores_type_key_and_params_never_text(): void
    {
        $notification = new FriendRequestedNotification('bob');

        self::assertSame(
            ['type' => 'friend_request', 'params' => ['from' => 'bob']],
            $notification->toDatabase(new User()),
        );
    }
}
