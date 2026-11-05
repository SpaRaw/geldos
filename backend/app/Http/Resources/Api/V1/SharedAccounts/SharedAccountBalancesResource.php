<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Domain\SharedAccounts\SettlementTransfer;
use App\Domain\SharedAccounts\SharedAccountBalances;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property SharedAccountBalances $resource
 */
final class SharedAccountBalancesResource extends JsonResource
{
    /**
     * @return array{members: list<array{user_id: int, net_cents: int}>, debts: list<array{from_user_id: int, to_user_id: int, cents: int}>, open_entry_count: int}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $members = [];

        foreach ($this->resource->netCents as $userId => $netCents) {
            $members[] = ['user_id' => $userId, 'net_cents' => $netCents];
        }

        return [
            'members' => $members,
            'debts' => array_map(
                static fn(SettlementTransfer $debt): array => [
                    'from_user_id' => $debt->fromUserId,
                    'to_user_id' => $debt->toUserId,
                    'cents' => $debt->cents,
                ],
                $this->resource->debts,
            ),
            'open_entry_count' => $this->resource->openEntryCount,
        ];
    }
}
