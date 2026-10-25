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
        if ($first->is($second)) {
            return false;
        }

        $pair = FriendPair::of($first->id, $second->id);

        return Friendship::query()
            ->where('user_low_id', $pair->lowId)
            ->where('user_high_id', $pair->highId)
            ->where('status', FriendshipStatus::Accepted)
            ->exists();
    }
}
