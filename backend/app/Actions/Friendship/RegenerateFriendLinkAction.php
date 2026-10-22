<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendToken;
use App\Models\User;

final readonly class RegenerateFriendLinkAction
{
    /**
     * Replaces the user's friend token. The previous token stops resolving at once.
     */
    public function handle(User $user): FriendToken
    {
        $token = FriendToken::generate();
        $user->friend_token = $token->value;
        $user->save();

        return $token;
    }
}
