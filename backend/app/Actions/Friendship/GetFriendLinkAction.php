<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendToken;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

final readonly class GetFriendLinkAction
{
    public function __construct(private ConnectionInterface $database) {}

    /**
     * Returns the user's friend token and creates it on first use.
     *
     * The row lock makes concurrent first reads agree on a single token.
     */
    public function handle(User $user): FriendToken
    {
        return $this->database->transaction(static function () use ($user): FriendToken {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($locked->friend_token !== null) {
                return new FriendToken($locked->friend_token);
            }

            $token = FriendToken::generate();
            $locked->friend_token = $token->value;
            $locked->save();

            return $token;
        });
    }
}
