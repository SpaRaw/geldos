<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Savings;

use App\Domain\Savings\SavingsProgress;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use App\Models\SavingsGoal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property SavingsGoal $resource
 */
final class SavingsGoalResource extends JsonResource
{
    /**
     * @throws MoneyOverflow
     *
     * @return array{id: int, account_id: int, name: string, target_cents: int, monthly_rate_cents: int, ends_on: string, current_cents: int, progress_bp: int}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $current = $this->resource->account->balance();

        return [
            'id' => $this->resource->id,
            'account_id' => $this->resource->account_id,
            'name' => $this->resource->name,
            'target_cents' => $this->resource->target_cents,
            'monthly_rate_cents' => $this->resource->monthly_rate_cents,
            'ends_on' => $this->resource->ends_on->toDateString(),
            'current_cents' => $current->cents(),
            'progress_bp' => new SavingsProgress()->basisPoints($current, Money::ofCents($this->resource->target_cents)),
        ];
    }
}
