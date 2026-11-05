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
            // Absolute on the API host (APP_URL), because the SPA runs on its own origin and loads it with `<img>`.
            // Built from APP_URL, not from the request, so a TLS-terminating proxy cannot turn it into http.
            // `v` changes with each upload and makes browsers reload a replaced image despite the stable path.
            'avatar_url' => $path === null
                ? null
                : mb_rtrim(config()->string('app.url'), '/')
                    . route('api.v1.users.avatar', ['user' => $this->resource->id, 'v' => AvatarVersion::of($path)], false),
        ];
    }
}
