<?php

declare(strict_types=1);

namespace App\Actions\Friendship;

use App\Domain\Friendship\FriendQrCode;
use App\Domain\Friendship\FriendQrSigner;
use App\Models\User;
use Illuminate\Support\Facades\Date;

final readonly class GenerateFriendQrAction
{
    public function __construct(
        private GetFriendLinkAction $getFriendLink,
        private FriendQrSigner $signer,
    ) {}

    public function handle(User $user): FriendQrCode
    {
        $token = $this->getFriendLink->handle($user);
        $expiresAt = Date::now()->getTimestamp() + FriendQrSigner::TTL_SECONDS;

        return new FriendQrCode($token, $expiresAt, $this->signer->sign($user->id, $token, $expiresAt));
    }
}
