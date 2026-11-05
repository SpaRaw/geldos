<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Friendship;

use App\Domain\Friendship\FriendQrCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Override;

/**
 * @property FriendQrCode $resource
 */
final class FriendQrResource extends JsonResource
{
    /**
     * The QR link is returned as a bare object, not wrapped in `data`.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array{url: string, expires_at: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $qr = $this->resource;
        $base = mb_rtrim(config()->string('app.frontend_url'), '/') . '/f/' . $qr->token->value;

        return [
            'url' => $base . '?' . http_build_query(['e' => $qr->expiresAt, 'c' => $qr->code]),
            'expires_at' => Date::createFromTimestamp($qr->expiresAt)->toIso8601String(),
        ];
    }
}
