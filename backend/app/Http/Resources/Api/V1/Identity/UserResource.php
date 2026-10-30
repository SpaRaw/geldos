<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Identity;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property User $resource
 */
final class UserResource extends JsonResource
{
    /**
     * The profile is returned as a bare object, not wrapped in `data`.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array{id: int, username: string, email: string, email_verified_at: string|null, avatar_url: string|null}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'username' => $this->resource->username,
            'email' => $this->resource->email,
            'email_verified_at' => $this->resource->email_verified_at?->toJSON(),
            'avatar_url' => new AvatarResource($this->resource)->toArray($request)['avatar_url'],
        ];
    }
}
