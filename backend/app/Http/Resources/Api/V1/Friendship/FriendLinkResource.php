<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Friendship;

use App\Domain\Friendship\FriendToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property FriendToken $resource
 */
final class FriendLinkResource extends JsonResource
{
    /**
     * The link is returned as a bare object, not wrapped in `data`.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array{token: string, url: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $token = $this->resource->value;

        return [
            'token' => $token,
            'url' => mb_rtrim(config()->string('app.frontend_url'), '/') . '/f/' . $token,
        ];
    }
}
