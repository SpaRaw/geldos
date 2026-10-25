<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Friendship\FriendshipStatus;
use App\Models\Friendship;
use App\Models\User;

final readonly class FriendshipPolicy
{
    public function accept(User $user, Friendship $friendship): bool
    {
        return $this->isPendingAddressee($user, $friendship);
    }

    public function decline(User $user, Friendship $friendship): bool
    {
        return $this->isPendingAddressee($user, $friendship);
    }

    private function isPendingAddressee(User $user, Friendship $friendship): bool
    {
        return $friendship->status === FriendshipStatus::Pending
            && $friendship->isMember($user)
            && $friendship->requester_id !== $user->id;
    }
}
