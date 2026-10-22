<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Friendship;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Shows who owns a friend link: only what is needed to recognise them.
 *
 * @property User $resource
 */
final class FriendLinkPreviewResource extends JsonResource
{
    /**
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array{user: array{id: int, username: string}}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'user' => [
                'id' => $this->resource->id,
                'username' => $this->resource->username,
            ],
        ];
    }
}
