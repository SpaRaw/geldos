<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendshipStatus;
use App\Models\Friendship;
use Illuminate\Support\Facades\Date;

final readonly class AcceptFriendRequestAction
{
    public function handle(Friendship $friendship): Friendship
    {
        $friendship->update([
            'status' => FriendshipStatus::Accepted,
            'accepted_at' => Date::now(),
        ]);

        return $friendship->load(['userLow:id,username', 'userHigh:id,username']);
    }
}
