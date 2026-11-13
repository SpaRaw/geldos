<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Ledger;

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A transaction seen from the account whose list is requested (route parameter `account`).
 *
 * @property Transaction $resource
 */
final class AccountTransactionResource extends JsonResource
{
    /**
     * @return array{id: int, account_id: int, counter_account_id: int|null, shared_account_id: int|null, type: string, amount_cents: int, booked_on: string, description: string|null, payment_method: string|null, card_digits: string|null, category: array{id: int, name: string}|null, shared_pot_movement_id: int|null, is_refund: bool, can_edit: bool, closed: bool, created_at: string, direction: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $viewed = $request->route('account');
        $incoming = $viewed instanceof Account && $this->resource->account_id !== $viewed->id;

        return [
            ...new TransactionResource($this->resource)->toArray($request),
            'direction' => $incoming ? 'in' : 'out',
        ];
    }
}
