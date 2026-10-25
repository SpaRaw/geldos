<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Models\Friendship;

final readonly class DeclineFriendRequestAction
{
    public function handle(Friendship $friendship): void
    {
        $friendship->delete();
    }
}
