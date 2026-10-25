<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use App\Models\User;

final readonly class RegenerateFriendLinkAction
{
    public function __construct(private FriendTokenHasher $hasher) {}

    /**
     * Replaces the user's friend token. The previous token stops resolving at once, because its hash is gone.
     */
    public function handle(User $user): FriendToken
    {
        $token = FriendToken::generate();
        $user->friend_token = $token->value;
        $user->friend_token_hash = $this->hasher->hash($token);
        $user->save();

        return $token;
    }
}
