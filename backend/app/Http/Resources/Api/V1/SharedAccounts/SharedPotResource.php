<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Domain\SharedAccounts\PotSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property PotSummary $resource
 */
final class SharedPotResource extends JsonResource
{
    /**
     * @return array{active: bool, balance_cents: int, card_digits: list<string>}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'active' => $this->resource->active,
            'balance_cents' => $this->resource->balance->cents(),
            'card_digits' => $this->resource->cardDigits,
        ];
    }
}
