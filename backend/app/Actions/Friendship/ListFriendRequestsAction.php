<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendshipStatus;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final readonly class ListFriendRequestsAction
{
    public const int LIMIT = 100;

    /**
     * Newest first, at most LIMIT per direction.
     *
     * @return array{incoming: Collection<int, Friendship>, outgoing: Collection<int, Friendship>}
     */
    public function handle(User $user): array
    {
        $pending = static fn() => Friendship::query()
            ->involving($user)
            ->where('status', FriendshipStatus::Pending)
            ->with(['userLow:id,username', 'userHigh:id,username'])
            ->latest('id')
            ->limit(self::LIMIT);

        return [
            'incoming' => $pending()->where('requester_id', '!=', $user->id)->get(),
            'outgoing' => $pending()->where('requester_id', $user->id)->get(),
        ];
    }
}
