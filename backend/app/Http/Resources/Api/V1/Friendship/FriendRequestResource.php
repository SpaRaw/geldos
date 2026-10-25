<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Friendship;

use App\Models\Friendship;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;
use Override;

/**
 * A friendship seen from the authenticated user: `user` is the other party.
 *
 * @property Friendship $resource
 */
final class FriendRequestResource extends JsonResource
{
    /**
     * @return array{id: int, status: string, user: array{id: int, username: string}}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        if (! $viewer instanceof User) {
            throw new LogicException('A friend request is only rendered for an authenticated user.');
        }

        $counterpart = $this->resource->counterpartOf($viewer);

        return [
            'id' => $this->resource->id,
            'status' => $this->resource->status->value,
            'user' => ['id' => $counterpart->id, 'username' => $counterpart->username],
        ];
    }
}
