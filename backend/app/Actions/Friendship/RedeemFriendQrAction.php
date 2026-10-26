<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\Exceptions\AlreadyFriends;
use App\Domain\Friendship\Exceptions\InvalidFriendQrCode;
use App\Domain\Friendship\Exceptions\OwnFriendLink;
use App\Domain\Friendship\FriendPair;
use App\Domain\Friendship\FriendQrCode;
use App\Domain\Friendship\FriendQrSigner;
use App\Domain\Friendship\FriendshipStatus;
use App\Domain\Friendship\FriendTokenHasher;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;

final readonly class RedeemFriendQrAction
{
    public function __construct(
        private FriendTokenHasher $hasher,
        private FriendQrSigner $signer,
    ) {}

    /**
     * Makes the scanner and the QR owner friends at once. An open request between them is accepted.
     *
     * An unknown token, a bad code and an expired code all fail alike, so the response reveals nothing.
     *
     * @throws InvalidFriendQrCode
     * @throws OwnFriendLink
     * @throws AlreadyFriends
     */
    public function handle(User $scanner, FriendQrCode $qr): Friendship
    {
        $owner = User::query()
            ->select(['id', 'username'])
            ->where('friend_token_hash', $this->hasher->hash($qr->token))
            ->first();

        if (
            $owner === null
            || ! $this->signer->verify($owner->id, $qr->token, $qr->expiresAt, $qr->code)
            || Date::now()->getTimestamp() > $qr->expiresAt
        ) {
            throw InvalidFriendQrCode::create();
        }

        if ($owner->is($scanner)) {
            throw OwnFriendLink::create();
        }

        $pair = FriendPair::of($scanner->id, $owner->id);
        $existing = Friendship::query()
            ->where('user_low_id', $pair->lowId)
            ->where('user_high_id', $pair->highId)
            ->first();

        if ($existing?->status === FriendshipStatus::Accepted) {
            throw AlreadyFriends::create();
        }

        try {
            $friendship = $existing ?? new Friendship([
                'user_low_id' => $pair->lowId,
                'user_high_id' => $pair->highId,
                'requester_id' => $scanner->id,
            ]);
            $friendship->fill(['status' => FriendshipStatus::Accepted, 'accepted_at' => Date::now()])->save();
        } catch (UniqueConstraintViolationException) {
            throw AlreadyFriends::create();
        }

        return $friendship->load(['userLow:id,username', 'userHigh:id,username']);
    }
}
