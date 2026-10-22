<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\Exceptions\FriendLinkNotFound;
use App\Domain\Friendship\Exceptions\OwnFriendLink;
use App\Domain\Friendship\FriendToken;
use App\Models\User;

final readonly class PreviewFriendLinkAction
{
    /**
     * Resolves the owner behind a friend token for the user who opened the link.
     *
     * @throws FriendLinkNotFound
     * @throws OwnFriendLink
     */
    public function handle(User $viewer, FriendToken $token): User
    {
        $owner = User::query()
            ->select(['id', 'username', 'friend_token'])
            ->where('friend_token', $token->value)
            ->first();

        // The lookup may be case-insensitive depending on the collation: only an exact match counts.
        if ($owner === null || ! hash_equals($owner->friend_token ?? '', $token->value)) {
            throw FriendLinkNotFound::create();
        }

        if ($owner->is($viewer)) {
            throw OwnFriendLink::create();
        }

        return $owner;
    }
}
