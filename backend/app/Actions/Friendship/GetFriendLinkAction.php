<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

final readonly class GetFriendLinkAction
{
    public function __construct(
        private ConnectionInterface $database,
        private FriendTokenHasher $hasher,
        private RegenerateFriendLinkAction $regenerate,
    ) {}

    /**
     * Returns the user's friend token and creates it on first use.
     *
     * Reading an existing token takes no lock. Only the first read locks the row and checks again, so
     * concurrent first reads agree on a single token.
     *
     * The lookup hash depends on APP_KEY. After a key rotation the stored hash is stale and the shown link
     * would not resolve, so a read re-computes it with the current key. The update only applies while the
     * stale hash is still in place, so it never overwrites a token regenerated in the meantime.
     */
    public function handle(User $user): FriendToken
    {
        $row = User::query()->select(['id', 'friend_token', 'friend_token_hash'])->findOrFail($user->id);

        if ($row->friend_token !== null) {
            $token = new FriendToken($row->friend_token);
            $this->healHash($row, $token);

            return $token;
        }

        return $this->database->transaction(function () use ($user): FriendToken {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            return $locked->friend_token !== null
                ? new FriendToken($locked->friend_token)
                : $this->regenerate->handle($locked);
        });
    }

    private function healHash(User $row, FriendToken $token): void
    {
        $current = $this->hasher->hash($token);

        if ($row->friend_token_hash === $current) {
            return;
        }

        User::query()
            ->whereKey($row->id)
            ->where('friend_token_hash', $row->friend_token_hash)
            ->update(['friend_token_hash' => $current]);
    }
}
