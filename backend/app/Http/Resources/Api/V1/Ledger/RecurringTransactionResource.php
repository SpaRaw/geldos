<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Ledger;

use App\Domain\Ledger\RecurrenceSchedule;
use App\Models\RecurringTransaction;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property RecurringTransaction $resource
 */
final class RecurringTransactionResource extends JsonResource
{
    /**
     * @return array{id: int, account_id: int, type: string, amount_cents: int, description: string|null, category: array{id: int, name: string}, interval: string, start_on: string, end_on: string|null, next_on: string|null, created_at: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $category = $this->resource->category;
        $nextOn = $this->nextOn()->format('Y-m-d');
        $ended = $this->resource->end_on !== null && $nextOn > $this->resource->end_on->toDateString();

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
            'next_on' => $ended ? null : $nextOn,
            'created_at' => $this->resource->created_at->toJSON(),
        ];
    }

    /**
     * Next booking date from today (Europe/Berlin, like the generator). Past the end date it no longer applies.
     */
    private function nextOn(): DateTimeImmutable
    {
        $schedule = new RecurrenceSchedule($this->resource->interval, $this->resource->start_on);

        return $schedule->nextOnOrAfter(CarbonImmutable::now('Europe/Berlin'));
    }
}
