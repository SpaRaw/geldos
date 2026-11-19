<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Models\SharedTransaction;
use App\Models\SharedTransactionShare;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property SharedTransaction $resource
 */
final class SharedTransactionResource extends JsonResource
{
    /**
     * `input_value` is cents in absolute mode and basis points (100 % = 10000) in percent mode.
     * `paid_by` is null while the payer is open; every member may claim such an entry (GEM-10, GEM-12). A booking the shared
     * account paid has no payer either, and a group card shows its holder (GEM-25).
     *
     * @return array{id: int, shared_account_id: int, type: string, amount_cents: int, booked_on: string, description: string|null, category: array{id: int, name: string}, paid_by: int|null, payment_method: string, card_digits: string|null, card_holder: array{id: int, name: string}|null, card_group: string|null, claimed: bool, closed: bool, created_by: int, split: array{mode: string, shares: list<array{user_id: int, share_cents: int, input_value: int|null}>}, can_edit: bool, can_claim: bool, can_release: bool, created_at: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $category = $this->resource->category;

        return [
            'id' => $this->resource->id,
            'shared_account_id' => $this->resource->shared_account_id,
            'type' => $this->resource->type->value,
            'amount_cents' => $this->resource->amount_cents,
            'booked_on' => $this->resource->booked_on->toDateString(),
            'description' => $this->resource->description,
            'category' => ['id' => $category->id, 'name' => $category->name],
            'paid_by' => $this->resource->paid_by,
            'payment_method' => $this->resource->payment_method->value,
            'card_digits' => $this->resource->card_digits,
            'card_holder' => $this->resource->cardHolder === null ? null : ['id' => $this->resource->cardHolder->id, 'name' => $this->resource->cardHolder->username],
            'card_group' => $this->resource->card_group_name,
            'claimed' => $this->resource->claimed_at !== null,
            'closed' => $this->resource->isClosed(),
            'created_by' => $this->resource->created_by,
            'split' => [
                'mode' => $this->resource->split_mode->value,
                'shares' => array_values($this->resource->shares
                    ->map(static fn(SharedTransactionShare $share): array => [
                        'user_id' => $share->user_id,
                        'share_cents' => $share->share_cents,
                        'input_value' => $share->input_value,
                    ])
                    ->all()),
            ],
            'can_edit' => ! $this->resource->isClosed() && ($request->user()?->can('update', $this->resource) ?? false),
            'can_claim' => ! $this->resource->isClosed() && $this->resource->isOpen(),
            'can_release' => ! $this->resource->isClosed() && ($request->user()?->can('release', $this->resource) ?? false),
            'created_at' => $this->resource->created_at->toJSON(),
        ];
    }
}
