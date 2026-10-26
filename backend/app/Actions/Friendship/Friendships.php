<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendPair;
use App\Domain\Friendship\FriendshipStatus;
use App\Models\Friendship;
use App\Models\User;

/**
 * Read-only friendship queries for other contexts (e.g. shared accounts).
 */
final readonly class Friendships
{
    public function areFriends(User $first, User $second): bool
    {
        return $this->isFriendId($first, $second->id);
    }

    public function isFriendId(User $user, int $otherId): bool
    {
        if ($user->id === $otherId) {
            return false;
        }

        $pair = FriendPair::of($user->id, $otherId);

        return Friendship::query()
            ->where('user_low_id', $pair->lowId)
            ->where('user_high_id', $pair->highId)
            ->where('status', FriendshipStatus::Accepted)
            ->exists();
    }
}
