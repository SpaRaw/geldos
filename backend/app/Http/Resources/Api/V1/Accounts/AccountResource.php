<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Accounts;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Models\Account;
use App\Models\AccountCardDigit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property Account $resource
 */
final class AccountResource extends JsonResource
{
    /**
     * @throws MoneyOverflow
     *
     * @return array{id: int, name: string, type: string, is_main: bool, opening_balance_cents: int, balance_cents: int, archived_at: string|null, card_digits: list<string>}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'name' => $this->resource->name,
            'type' => $this->resource->type->value,
            'is_main' => $this->resource->is_main,
            'opening_balance_cents' => $this->resource->opening_balance_cents,
            'balance_cents' => $this->resource->balance()->cents(),
            'archived_at' => $this->resource->archived_at?->toJSON(),
            'card_digits' => array_values(
                $this->resource->loadMissing('cardDigits')->cardDigits
                    ->map(static fn(AccountCardDigit $cardDigit): string => $cardDigit->digits)
                    ->all(),
            ),
        ];
    }
}
