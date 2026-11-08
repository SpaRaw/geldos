<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Models\SharedPotMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property SharedPotMovement $resource
 */
final class PotMovementResource extends JsonResource
{
    /**
     * The private account stays with its owner: other members see who moved money, not from which account (KON-09).
     *
     * @return array{id: int, user_id: int, kind: string, amount_cents: int, booked_on: string, description: string|null, account_id: int|null, can_edit: bool, created_at: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $own = $request->user()?->getAuthIdentifier() === $this->resource->user_id;

        return [
            'id' => $this->resource->id,
            'user_id' => $this->resource->user_id,
            'kind' => $this->resource->kind->value,
            'amount_cents' => $this->resource->amount_cents,
            'booked_on' => $this->resource->booked_on->toDateString(),
            'description' => $this->resource->description,
            'account_id' => $own ? $this->resource->account_id : null,
            'can_edit' => $own,
            'created_at' => $this->resource->created_at->toJSON(),
        ];
    }
}
