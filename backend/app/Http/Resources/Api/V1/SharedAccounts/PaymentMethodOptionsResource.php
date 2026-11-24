<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\PaymentOptions;
use App\Models\AccountCardDigit;
use App\Models\SharedAccountCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * KON-09: members see the card endings of each other's private accounts with the owner's name, never the account itself.
 * A foreign group card shows the name of its group only (TRA-07).
 *
 * @property PaymentOptions $resource
 */
final class PaymentMethodOptionsResource extends JsonResource
{
    /**
     * @return array{private_cards: list<array{id: int, digits: string, owner: array{id: int, name: string}}>, group_cards: list<array{id: int, digits: string, holder: array{id: int, name: string}}>, foreign_group_cards: list<array{id: int, digits: string, group: array{id: int, name: string}}>, shared_transfer: bool, last_used: array{payment_method: string, card_id: int|null}}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'private_cards' => array_values($this->resource->privateCards
                ->map(static fn(AccountCardDigit $card): array => [
                    'id' => $card->id,
                    'digits' => $card->digits,
                    'owner' => ['id' => $card->account->user->id, 'name' => $card->account->user->username],
                ])
                ->all()),
            'group_cards' => array_values($this->resource->groupCards
                ->map(static fn(SharedAccountCard $card): array => [
                    'id' => $card->id,
                    'digits' => $card->digits,
                    'holder' => ['id' => $card->holder->id, 'name' => $card->holder->username],
                ])
                ->all()),
            'foreign_group_cards' => array_values($this->resource->foreignGroupCards
                ->map(static fn(SharedAccountCard $card): array => [
                    'id' => $card->id,
                    'digits' => $card->digits,
                    'group' => ['id' => $card->sharedAccount->id, 'name' => $card->sharedAccount->name],
                ])
                ->all()),
            'shared_transfer' => $this->resource->sharedTransfer,
            'last_used' => [
                'payment_method' => $this->resource->lastUsed->method->value,
                'card_id' => $this->resource->lastUsed->usesCard() ? $this->resource->lastUsed->cardId : null,
            ],
        ];
    }
}
