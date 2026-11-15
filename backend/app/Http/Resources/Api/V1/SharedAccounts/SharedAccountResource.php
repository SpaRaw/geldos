<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Models\SharedAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property SharedAccount $resource
 */
final class SharedAccountResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, settlement_mode: string, has_bank_account: bool, bank_balance_cents: int, members: AnonymousResourceCollection, cards: AnonymousResourceCollection|list<never>}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'name' => $this->resource->name,
            'settlement_mode' => $this->resource->settlement_mode->value,
            'has_bank_account' => $this->resource->has_bank_account,
            'bank_balance_cents' => $this->resource->bankBalanceCents(),
            'members' => MemberResource::collection($this->resource->members),
            'cards' => $this->resource->has_bank_account ? SharedAccountCardResource::collection($this->resource->cards) : [],
        ];
    }
}
