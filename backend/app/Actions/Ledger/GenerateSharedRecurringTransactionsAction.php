<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Actions\SharedAccounts\CreateRecurringSharedTransactionAction;
use App\Domain\Ledger\RecurrenceSchedule;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitParticipant;
use App\Models\RecurringTransaction;
use App\Models\SharedTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

final readonly class GenerateSharedRecurringTransactionsAction
{
    public function __construct(
        private CreateRecurringSharedTransactionAction $createRecurring,
        private LoggerInterface $logger,
    ) {}

    /**
     * Books all due occurrences of shared rules through the shared transaction use case (mirror included).
     * Safe to re-run: booked occurrences are skipped and the unique index stops a concurrent duplicate.
     * An occurrence that can no longer be booked (member left, split no longer valid) is logged and skipped.
     *
     * @return int number of shared transactions created
     */
    public function handle(CarbonImmutable $today): int
    {
        $booked = 0;

        $rules = RecurringTransaction::query()
            ->whereNotNull('shared_account_id')
            ->whereNull('pot_movement_kind')
            ->whereDate('start_on', '<=', $today->toDateString())
            ->with(['user', 'sharedAccount.members', 'payer', 'category', 'cardAccount'])
            ->lazyById();

        foreach ($rules as $rule) {
            $booked += $this->bookDueOccurrences($rule, $today);
        }

        return $booked;
    }

    private function bookDueOccurrences(RecurringTransaction $rule, CarbonImmutable $today): int
    {
        $split = $rule->split();

        if (($rule->paid_by === null && ! $rule->sharedPaymentMethod()->paidByShared()) || ! $this->everyoneIsMember($rule, $split)) {
            $this->logger->warning('Skipped shared recurring rule: creator, payer or participant is no longer a member.', [
                'recurring_transaction_id' => $rule->id,
            ]);

            return 0;
        }

        $schedule = new RecurrenceSchedule($rule->interval, $rule->start_on);
        $limit = $rule->end_on !== null && $rule->end_on->lessThan($today) ? $rule->end_on : $today;

        $alreadyBooked = [];

        foreach (SharedTransaction::query()->where('recurring_transaction_id', $rule->id)->get(['booked_on']) as $existing) {
            $alreadyBooked[$existing->booked_on->toDateString()] = true;
        }

        $booked = 0;

        foreach ($schedule->dueUntil($limit) as $date) {
            $bookedOn = CarbonImmutable::instance($date);

            if (array_key_exists($bookedOn->toDateString(), $alreadyBooked)) {
                continue;
            }

            if ($this->book($rule, $split, $bookedOn)) {
                ++$booked;
            }
        }

        return $booked;
    }

    private function book(RecurringTransaction $rule, Split $split, CarbonImmutable $bookedOn): bool
    {
        try {
            $this->createRecurring->handle($rule, $split, $bookedOn);
        } catch (UniqueConstraintViolationException) {
            return false;
        } catch (CardUnavailable|PotNotActive|BookClosed $unavailable) {
            $this->logger->warning('Skipped shared recurring booking: card, bank account or linked group is unavailable.', [
                'recurring_transaction_id' => $rule->id,
                'booked_on' => $bookedOn->toDateString(),
                'reason' => $unavailable->getMessage(),
            ]);

            return false;
        } catch (InvalidSplit|SplitSumMismatch $invalid) {
            $this->logger->warning('Skipped shared recurring booking: split is invalid.', [
                'recurring_transaction_id' => $rule->id,
                'booked_on' => $bookedOn->toDateString(),
                'reason' => $invalid->getMessage(),
            ]);

            return false;
        }

        return true;
    }

    private function everyoneIsMember(RecurringTransaction $rule, Split $split): bool
    {
        $wanted = array_values(array_unique([
            $rule->user_id,
            ...($rule->paid_by === null ? [] : [$rule->paid_by]),
            ...array_map(static fn(SplitParticipant $participant): int => $participant->userId, $split->participants),
        ]));

        return $rule->sharedAccount?->members()->whereIn('users.id', $wanted)->count() === count($wanted);
    }
}
