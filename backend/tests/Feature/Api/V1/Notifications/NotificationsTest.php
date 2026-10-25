<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Notifications;

use App\Actions\Notifications\CountUnreadNotificationsAction;
use App\Actions\Notifications\ListNotificationsAction;
use App\Actions\Notifications\MarkAllNotificationsReadAction;
use App\Actions\Notifications\MarkNotificationReadAction;
use App\Http\Controllers\Api\V1\Notifications\ListNotificationsController;
use App\Http\Controllers\Api\V1\Notifications\MarkAllNotificationsReadController;
use App\Http\Controllers\Api\V1\Notifications\MarkNotificationReadController;
use App\Http\Controllers\Api\V1\Notifications\UnreadNotificationCountController;
use App\Http\Requests\Api\V1\Notifications\ListNotificationsRequest;
use App\Http\Resources\Api\V1\Notifications\NotificationResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\FriendRequestedNotification;
use Tests\TestCase;

#[CoversClass(ListNotificationsController::class)]
#[CoversClass(ListNotificationsAction::class)]
#[CoversClass(ListNotificationsRequest::class)]
#[CoversClass(NotificationResource::class)]
#[CoversClass(UnreadNotificationCountController::class)]
#[CoversClass(CountUnreadNotificationsAction::class)]
#[CoversClass(MarkNotificationReadController::class)]
#[CoversClass(MarkNotificationReadAction::class)]
#[CoversClass(MarkAllNotificationsReadController::class)]
#[CoversClass(MarkAllNotificationsReadAction::class)]
final class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected_everywhere(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->getJson('/api/v1/notifications/unread-count')->assertUnauthorized();
        $this->postJson('/api/v1/notifications/read-all')->assertUnauthorized();
        $this->postJson('/api/v1/notifications/' . fake()->uuid() . '/read')->assertUnauthorized();
    }

    public function test_list_returns_key_and_params_with_the_agreed_fields_only(): void
    {
        $user = User::factory()->createOne();
        $notification = $this->notify($user, 'bob');

        $this->actingAs($user)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0', [
                'id' => $notification->id,
                'type' => 'friend_request',
                'data' => ['from' => 'bob'],
                'read_at' => null,
                'created_at' => $notification->created_at?->toJSON(),
            ]);
    }

    public function test_list_is_empty_for_users_without_notifications(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.next_cursor', null);
    }

    public function test_list_shows_newest_first(): void
    {
        $user = User::factory()->createOne();
        $this->notifyAt($user, 'old', CarbonImmutable::parse('2026-01-01 10:00:00'));
        $this->notifyAt($user, 'new', CarbonImmutable::parse('2026-01-03 10:00:00'));
        $this->notifyAt($user, 'mid', CarbonImmutable::parse('2026-01-02 10:00:00'));

        $this->actingAs($user)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.data.from', 'new')
            ->assertJsonPath('data.1.data.from', 'mid')
            ->assertJsonPath('data.2.data.from', 'old');
    }

    public function test_list_is_cursor_paginated_by_20(): void
    {
        $user = User::factory()->createOne();

        foreach (range(1, 25) as $i) {
            $this->notifyAt($user, 'n' . $i, CarbonImmutable::parse('2026-01-01 10:00:00')->addMinutes($i));
        }

        $first = $this->actingAs($user)->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0.data.from', 'n25');

        $cursor = $first->json('meta.next_cursor');
        self::assertIsString($cursor);

        $this->actingAs($user)->getJson('/api/v1/notifications?cursor=' . urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.data.from', 'n5')
            ->assertJsonPath('meta.next_cursor', null);
    }

    public function test_list_shows_own_notifications_only(): void
    {
        $user = User::factory()->createOne();
        $this->notify($user, 'mine');
        $this->notify(User::factory()->createOne(), 'theirs');

        $this->actingAs($user)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.data.from', 'mine');
    }

    public function test_unread_count_counts_own_unread_only(): void
    {
        $user = User::factory()->createOne();
        $this->notify($user);
        $this->notify($user);
        $this->notify($user)->markAsRead();
        $this->notify(User::factory()->createOne());

        $this->actingAs($user)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertExactJson(['count' => 2]);
    }

    public function test_mark_read_returns_204_and_sets_read_at(): void
    {
        $user = User::factory()->createOne();
        $notification = $this->notify($user);

        $this->actingAs($user)
            ->postJson('/api/v1/notifications/' . $notification->id . '/read')
            ->assertNoContent();

        self::assertNotNull($notification->refresh()->read_at);
    }

    public function test_mark_read_keeps_the_original_read_time(): void
    {
        $user = User::factory()->createOne();
        $notification = $this->notify($user);
        $this->travelTo(CarbonImmutable::parse('2026-02-01 08:00:00'));
        $this->actingAs($user)->postJson('/api/v1/notifications/' . $notification->id . '/read')->assertNoContent();
        $this->travelTo(CarbonImmutable::parse('2026-02-02 08:00:00'));
        $this->actingAs($user)->postJson('/api/v1/notifications/' . $notification->id . '/read')->assertNoContent();

        self::assertSame('2026-02-01 08:00:00', $notification->refresh()->read_at?->format('Y-m-d H:i:s'));
    }

    public function test_mark_read_of_a_foreign_notification_is_404_and_changes_nothing(): void
    {
        $foreign = $this->notify(User::factory()->createOne());

        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/notifications/' . $foreign->id . '/read')
            ->assertNotFound();

        self::assertNull($foreign->refresh()->read_at);
    }

    public function test_mark_read_of_an_unknown_id_is_404(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->postJson('/api/v1/notifications/not-a-uuid/read')->assertNotFound();
        $this->actingAs($user)->postJson('/api/v1/notifications/' . fake()->uuid() . '/read')->assertNotFound();
    }

    public function test_read_all_marks_own_unread_and_leaves_others(): void
    {
        $user = User::factory()->createOne();
        $mine = $this->notify($user);
        $other = $this->notify(User::factory()->createOne());

        $this->actingAs($user)->postJson('/api/v1/notifications/read-all')->assertNoContent();

        self::assertNotNull($mine->refresh()->read_at);
        self::assertNull($other->refresh()->read_at);
    }

    public function test_listing_needs_the_same_queries_however_many_notifications_exist(): void
    {
        $user = User::factory()->createOne();

        foreach (range(1, 3) as $i) {
            $this->notify($user, 'n' . $i);
        }

        $this->actingAs($user);
        DB::enableQueryLog();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(3, 'data');
        $fewQueries = count(DB::getQueryLog());

        foreach (range(4, 25) as $i) {
            $this->notify($user, 'n' . $i);
        }

        DB::flushQueryLog();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(20, 'data');
        $manyQueries = count(DB::getQueryLog());

        self::assertSame($fewQueries, $manyQueries);
    }

    public function test_list_rejects_invalid_cursor_query(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/notifications?cursor[]=x')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cursor');
    }

    private function notify(User $user, string $from = 'anna'): DatabaseNotification
    {
        $notification = new FriendRequestedNotification($from);
        $notification->id = Str::uuid()->toString();
        $user->notify($notification);

        return $user->notifications()->findOrFail($notification->id);
    }

    private function notifyAt(User $user, string $from, CarbonImmutable $at): DatabaseNotification
    {
        $notification = $this->notify($user, $from);
        $notification->forceFill(['created_at' => $at])->save();

        return $notification;
    }
}
