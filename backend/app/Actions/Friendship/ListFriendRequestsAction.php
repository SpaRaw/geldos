<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendshipStatus;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListFriendRequestsAction
{
    public const string INCOMING_PAGE = 'incoming_page';

    public const string OUTGOING_PAGE = 'outgoing_page';

    /**
     * Pending requests, newest first, one page per direction.
     *
     * @return array{incoming: LengthAwarePaginator<int, Friendship>, outgoing: LengthAwarePaginator<int, Friendship>}
     */
    public function handle(User $user, int $perPage): array
    {
        return [
            'incoming' => $this->pending($user)
                ->where('requester_id', '!=', $user->id)
                ->paginate($perPage, pageName: self::INCOMING_PAGE),
            'outgoing' => $this->pending($user)
                ->where('requester_id', $user->id)
                ->paginate($perPage, pageName: self::OUTGOING_PAGE),
        ];
    }

    /**
     * @return Builder<Friendship>
     */
    private function pending(User $user): Builder
    {
        return Friendship::query()
            ->involving($user)
            ->where('status', FriendshipStatus::Pending)
            ->with(['userLow:id,username', 'userHigh:id,username'])
            ->latest('id');
    }
}
