<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Identity;

use App\Domain\Identity\AvatarVersion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * The avatar of a user as seen by the SPA. The storage path never leaves the server: clients only get the URL of
 * the authenticated endpoint that streams the image.
 *
 * @property User $resource
 */
final class AvatarResource extends JsonResource
{
    /**
     * Returned as a bare object, not wrapped in `data`.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array{avatar_url: string|null}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $path = $this->resource->avatar_path;

        return [
            // Relative, so it works on every origin that serves the SPA. `v` changes with each upload and makes
            // browsers reload a replaced image despite the stable path.
            'avatar_url' => $path === null
                ? null
                : route('api.v1.users.avatar', ['user' => $this->resource->id, 'v' => AvatarVersion::of($path)], false),
        ];
    }
}
