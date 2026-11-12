<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Ledger\RecurrenceSchedule;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class GenerateRecurringTransactionsAction
{
    /**
     * Books all occurrences due up to $today that are not booked yet. Safe to re-run:
     * existing occurrences are skipped and the unique index stops a concurrent duplicate.
     * Rules on archived accounts are skipped (archiving blocks new bookings).
     *
     * @return int number of transactions created
     */
    public function handle(CarbonImmutable $today): int
    {
        $booked = 0;
        $day = $today->toDateString();

        $rules = RecurringTransaction::query()
            ->whereNotNull('account_id')
            ->whereNull('pot_movement_kind')
            ->whereDate('start_on', '<=', $day)
            ->whereHas('account', static function (Builder $query): void {
                $query->whereNull('archived_at');
            })
            ->with('account')
            ->lazyById();

        foreach ($rules as $rule) {
            $booked += $this->bookDueOccurrences($rule, $today);
        }

        return $booked;
    }

    private function bookDueOccurrences(RecurringTransaction $rule, CarbonImmutable $today): int
    {
        $account = $rule->account;

        if ($account === null) {
            return 0;
        }

        $schedule = new RecurrenceSchedule($rule->interval, $rule->start_on);
        $limit = $rule->end_on !== null && $rule->end_on->lessThan($today) ? $rule->end_on : $today;

        $alreadyBooked = [];

        foreach (Transaction::query()->where('recurring_transaction_id', $rule->id)->get(['booked_on']) as $existing) {
            $alreadyBooked[$existing->booked_on->toDateString()] = true;
        }

        $booked = 0;

        foreach ($schedule->dueUntil($limit) as $date) {
            $bookedOn = CarbonImmutable::instance($date);

            if (array_key_exists($bookedOn->toDateString(), $alreadyBooked)) {
                continue;
            }

            try {
                $transaction = $account->transactions()->make([
                    'type' => $rule->type,
                    'amount_cents' => $rule->amount_cents,
                    'booked_on' => $bookedOn,
                    'description' => $rule->description,
                    'category_id' => $rule->category_id,
                    'payment_method' => $rule->payment_method,
                    'card_digits' => $rule->card_digits,
                ]);
                $transaction->user_id = $rule->user_id;
                $transaction->recurring_transaction_id = $rule->id;
                $transaction->save();
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            ++$booked;
        }

        return $booked;
    }
}
