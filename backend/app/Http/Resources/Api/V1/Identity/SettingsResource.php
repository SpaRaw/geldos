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
final class SettingsResource extends JsonResource
{
    /**
     * The settings are returned as a bare object, not wrapped in `data`.
     *
     * @var string|null
     */
    public static $wrap = null;

    /**
     * @return array{locale: string, paypal_me_name: string|null, two_factor: 'email'|'totp'|null}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'locale' => $this->resource->locale->value,
            'paypal_me_name' => $this->resource->paypal_me_name,
            'two_factor' => $this->resource->hasTwoFactorEnabled() ? $this->resource->two_factor_method?->value : null,
        ];
    }
}
