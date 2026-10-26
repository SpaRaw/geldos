<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Ledger;

use App\Models\RecurringTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property RecurringTransaction $resource
 */
final class RecurringTransactionResource extends JsonResource
{
    /**
     * @return array{id: int, account_id: int, type: string, amount_cents: int, description: string|null, category: array{id: int, name: string}, interval: string, start_on: string, end_on: string|null, created_at: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $category = $this->resource->category;

        return [
            'id' => $this->resource->id,
            'account_id' => $this->resource->account_id,
            'type' => $this->resource->type->value,
            'amount_cents' => $this->resource->amount_cents,
            'description' => $this->resource->description,
            'category' => ['id' => $category->id, 'name' => $category->name],
            'interval' => $this->resource->interval->value,
            'start_on' => $this->resource->start_on->toDateString(),
            'end_on' => $this->resource->end_on?->toDateString(),
            'created_at' => $this->resource->created_at->toJSON(),
        ];
    }
}
