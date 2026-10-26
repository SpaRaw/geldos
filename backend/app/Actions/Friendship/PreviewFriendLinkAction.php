<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\Exceptions\FriendLinkNotFound;
use App\Domain\Friendship\Exceptions\OwnFriendLink;
use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use App\Models\User;

final readonly class PreviewFriendLinkAction
{
    public function __construct(private FriendTokenHasher $hasher) {}

    /**
     * Resolves the owner behind a friend token for the user who opened the link.
     *
     * @throws FriendLinkNotFound
     * @throws OwnFriendLink
     */
    public function handle(User $viewer, FriendToken $token): User
    {
        // A token that differs only in case has a different hash, so the collation cannot widen the match.
        $owner = User::query()
            ->select(['id', 'username', 'locale'])
            ->where('friend_token_hash', $this->hasher->hash($token))
            ->first();

        if ($owner === null) {
            throw FriendLinkNotFound::create();
        }

        if ($owner->is($viewer)) {
            throw OwnFriendLink::create();
        }

        return $owner;
    }
}
