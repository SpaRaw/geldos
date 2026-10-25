<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendToken;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

final readonly class GetFriendLinkAction
{
    public function __construct(
        private ConnectionInterface $database,
        private RegenerateFriendLinkAction $regenerate,
    ) {}

    /**
     * Returns the user's friend token and creates it on first use.
     *
     * Reading an existing token takes no lock. Only the first read locks the row and checks again, so
     * concurrent first reads agree on a single token.
     */
    public function handle(User $user): FriendToken
    {
        $stored = User::query()->select(['id', 'friend_token'])->findOrFail($user->id)->friend_token;

        if ($stored !== null) {
            return new FriendToken($stored);
        }

        return $this->database->transaction(function () use ($user): FriendToken {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            return $locked->friend_token !== null
                ? new FriendToken($locked->friend_token)
                : $this->regenerate->handle($locked);
        });
    }
}
