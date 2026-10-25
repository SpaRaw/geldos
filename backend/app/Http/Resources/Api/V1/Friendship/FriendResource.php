<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Friendship;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Another user as seen by a friend: only what is needed to recognise them.
 *
 * @property User $resource
 */
final class FriendResource extends JsonResource
{
    /**
     * @return array{id: int, username: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'username' => $this->resource->username,
        ];
    }
}
