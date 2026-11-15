<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Models\SharedAccountCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A group card (GEM-24): the last four digits and the member who holds it.
 *
 * @property SharedAccountCard $resource
 */
final class SharedAccountCardResource extends JsonResource
{
    /**
     * @return array{id: int, digits: string, holder: array{id: int, name: string}}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'digits' => $this->resource->digits,
            'holder' => [
                'id' => $this->resource->holder->id,
                'name' => $this->resource->holder->username,
            ],
        ];
    }
}
