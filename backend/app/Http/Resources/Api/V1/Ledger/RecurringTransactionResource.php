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
     * @return array{id: int, account_id: int|null, shared_account_id: int|null, paid_by: int|null, paid_from_pot: bool, pot_movement_kind: string|null, split: array{mode: string, participants: list<array{user_id: int, value: int|null}>}|null, type: string, amount_cents: int, description: string|null, payment_method: string|null, card_digits: string|null, category: array{id: int, name: string}|null, interval: string, start_on: string, end_on: string|null, next_on: string|null, created_at: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $category = $this->resource->category;
        $split = $this->resource->isShared() ? $this->resource->split() : null;
        $nextOn = $this->nextOn()->format('Y-m-d');
        $ended = $this->resource->end_on !== null && $nextOn > $this->resource->end_on->toDateString();

        return [
            'id' => $this->resource->id,
            'account_id' => $this->resource->account_id,
            'shared_account_id' => $this->resource->shared_account_id,
            'paid_by' => $this->resource->paid_by,
            'paid_from_pot' => $this->resource->paid_from_pot,
            'pot_movement_kind' => $this->resource->pot_movement_kind?->value,
            'split' => $split === null ? null : [
                'mode' => $split->mode->value,
                'participants' => array_map(
                    static fn(int $userId, ?int $value): array => ['user_id' => $userId, 'value' => $value],
                    array_keys($split->inputValues()),
                    $split->inputValues(),
                ),
            ],
            'type' => $this->resource->type->value,
            'amount_cents' => $this->resource->amount_cents,
            'description' => $this->resource->description,
            'payment_method' => $this->resource->payment_method?->value,
            'card_digits' => $this->resource->card_digits,
            'category' => $category === null ? null : ['id' => $category->id, 'name' => $category->name],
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
