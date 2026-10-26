<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\Exceptions\AlreadyFriends;
use App\Domain\Friendship\Exceptions\FriendLinkNotFound;
use App\Domain\Friendship\Exceptions\FriendRequestPending;
use App\Domain\Friendship\Exceptions\OwnFriendLink;
use App\Domain\Friendship\FriendPair;
use App\Domain\Friendship\FriendshipStatus;
use App\Domain\Friendship\FriendToken;
use App\Models\Friendship;
use App\Models\User;
use App\Notifications\FriendRequestReceived;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class SendFriendRequestAction
{
    public function __construct(private PreviewFriendLinkAction $previewFriendLink) {}

    /**
     * @throws FriendLinkNotFound
     * @throws OwnFriendLink
     * @throws AlreadyFriends
     * @throws FriendRequestPending
     */
    public function handle(User $requester, FriendToken $token): Friendship
    {
        $addressee = $this->previewFriendLink->handle($requester, $token);
        $pair = FriendPair::of($requester->id, $addressee->id);

        $existing = Friendship::query()
            ->where('user_low_id', $pair->lowId)
            ->where('user_high_id', $pair->highId)
            ->first();

        if ($existing !== null) {
            throw $existing->status === FriendshipStatus::Accepted
                ? AlreadyFriends::create()
                : FriendRequestPending::create();
        }

        try {
            $friendship = Friendship::query()->create([
                'user_low_id' => $pair->lowId,
                'user_high_id' => $pair->highId,
                'requester_id' => $requester->id,
                'status' => FriendshipStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw FriendRequestPending::create();
        }

        // The preview loads a minimal column set; notifying needs the full user (locale).
        $addressee->refresh()->notify(new FriendRequestReceived($requester->id, $requester->username));

        return $friendship->load(['userLow:id,username', 'userHigh:id,username']);
    }
}
