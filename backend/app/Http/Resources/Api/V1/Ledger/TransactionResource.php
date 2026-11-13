<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Ledger;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property Transaction $resource
 */
final class TransactionResource extends JsonResource
{
    /**
     * @return array{id: int, account_id: int, counter_account_id: int|null, shared_account_id: int|null, type: string, amount_cents: int, booked_on: string, description: string|null, payment_method: string|null, card_digits: string|null, category: array{id: int, name: string}|null, shared_pot_movement_id: int|null, is_refund: bool, can_edit: bool, closed: bool, created_at: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $category = $this->resource->category;
        // The group a mirror row belongs to (VER-06, VER-07). It is edited there.
        $sharedAccountId = $this->resource->shared_transaction_id === null ? null : $this->resource->sharedTransaction?->shared_account_id;

        if ($this->resource->shared_pot_movement_id !== null) {
            $sharedAccountId = $this->resource->sharedPotMovement?->pot?->shared_account_id;
        }

        $closed = $this->resource->isClosed();

        return [
            'id' => $this->resource->id,
            'account_id' => $this->resource->account_id,
            'counter_account_id' => $this->resource->counter_account_id,
            'shared_account_id' => $sharedAccountId,
            'type' => $this->resource->type->value,
            'amount_cents' => $this->resource->amount_cents,
            'booked_on' => $this->resource->booked_on->toDateString(),
            'description' => $this->resource->description,
            'payment_method' => $this->resource->payment_method?->value,
            'card_digits' => $this->resource->card_digits,
            'category' => $category === null ? null : ['id' => $category->id, 'name' => $category->name],
            'shared_pot_movement_id' => $this->resource->shared_pot_movement_id,
            'is_refund' => $this->resource->is_refund,
            'can_edit' => !$closed && ($request->user()?->can('update', $this->resource) ?? false),
            'closed' => $closed,
            'created_at' => $this->resource->created_at->toJSON(),
        ];
    }
}
