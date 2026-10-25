<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendshipStatus;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListFriendsAction
{
    /**
     * Accepted friends by username. The page size is capped by the caller.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function handle(User $user, int $perPage): LengthAwarePaginator
    {
        return User::query()
            ->select(['id', 'username'])
            ->where(static function (Builder $query) use ($user): void {
                $query
                    ->whereIn('id', Friendship::query()->select('user_high_id')
                        ->where('user_low_id', $user->id)->where('status', FriendshipStatus::Accepted))
                    ->orWhereIn('id', Friendship::query()->select('user_low_id')
                        ->where('user_high_id', $user->id)->where('status', FriendshipStatus::Accepted));
            })
            ->orderBy('username')
            ->orderBy('id')
            ->paginate($perPage);
    }
}
