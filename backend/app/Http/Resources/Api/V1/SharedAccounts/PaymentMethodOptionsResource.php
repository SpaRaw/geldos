<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Models\AccountCardDigit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Override;

/**
 * KON-09: members see the card endings of each other's private accounts with the owner's name, never the account itself.
 *
 * @property Collection<int, AccountCardDigit> $resource
 */
final class PaymentMethodOptionsResource extends JsonResource
{
    /**
     * @return array{private_cards: list<array{id: int, digits: string, owner: array{id: int, name: string}}>}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'private_cards' => array_values($this->resource
                ->map(static fn(AccountCardDigit $card): array => [
                    'id' => $card->id,
                    'digits' => $card->digits,
                    'owner' => ['id' => $card->account->user->id, 'name' => $card->account->user->username],
                ])
                ->all()),
        ];
    }
}
