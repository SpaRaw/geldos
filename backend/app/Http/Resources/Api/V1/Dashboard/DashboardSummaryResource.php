<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Dashboard;

use App\Domain\Dashboard\MonthSummary;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property MonthSummary $resource
 */
final class DashboardSummaryResource extends JsonResource
{
    /**
     * @throws MoneyOverflow
     *
     * @return array{income_cents: int, expense_cents: int, savings_rates_cents: int, net_contributions_cents: int, free_cents: int}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'income_cents' => $this->resource->income->cents(),
            'expense_cents' => $this->resource->expense->cents(),
            'savings_rates_cents' => $this->resource->savingsRates->cents(),
            'net_contributions_cents' => $this->resource->netContributions->cents(),
            'free_cents' => $this->resource->free()->cents(),
        ];
    }
}
