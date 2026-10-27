<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendPair;
use App\Domain\Friendship\FriendshipStatus;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final readonly class RemoveFriendAction
{
    /**
     * Deletes only the friendship row. Shared accounts and memberships stay (FRE-05).
     *
     * @throws ModelNotFoundException<Friendship> when the two users are not friends
     */
    public function handle(User $user, User $friend): void
    {
        if ($user->id === $friend->id) {
            throw new ModelNotFoundException()->setModel(Friendship::class);
        }

        $pair = FriendPair::of($user->id, $friend->id);

        Friendship::query()
            ->where('user_low_id', $pair->lowId)
            ->where('user_high_id', $pair->highId)
            ->where('status', FriendshipStatus::Accepted)
            ->firstOrFail()
            ->delete();
    }
}
