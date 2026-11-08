<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Actions\SharedAccounts\CreatePotMovementAction;
use App\Actions\SharedAccounts\TargetAccountResolver;
use App\Domain\Ledger\RecurrenceSchedule;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

final readonly class GeneratePotMovementsAction
{
    public function __construct(
        private CreatePotMovementAction $createPotMovement,
        private TargetAccountResolver $targetAccount,
        private LoggerInterface $logger,
    ) {}

    /**
     * GEM-18, TRA-05: books all due contributions and payouts of pot movement rules. Safe to re-run: booked occurrences
     * are skipped and the unique index stops a concurrent duplicate. A rule whose creator left, or whose pot is off, is
     * logged and skipped.
     *
     * @return int number of movements created
     */
    public function handle(CarbonImmutable $today): int
    {
        $booked = 0;

        $rules = RecurringTransaction::query()
            ->whereNotNull('pot_movement_kind')
            ->whereDate('start_on', '<=', $today->toDateString())
            ->with(['user', 'sharedAccount', 'account'])
            ->lazyById();

        foreach ($rules as $rule) {
            $booked += $this->bookDueOccurrences($rule, $today);
        }

        return $booked;
    }

    private function bookDueOccurrences(RecurringTransaction $rule, CarbonImmutable $today): int
    {
        $creator = $rule->user;
        $sharedAccount = $rule->sharedAccount;

        if ($sharedAccount === null || ! $sharedAccount->hasMember($creator)) {
            $this->logger->warning('Skipped pot movement rule: creator is no longer a member.', ['recurring_transaction_id' => $rule->id]);

            return 0;
        }

        $schedule = new RecurrenceSchedule($rule->interval, $rule->start_on);
        $limit = $rule->end_on !== null && $rule->end_on->lessThan($today) ? $rule->end_on : $today;

        $alreadyBooked = [];

        foreach (SharedPotMovement::query()->where('recurring_transaction_id', $rule->id)->get(['booked_on']) as $existing) {
            $alreadyBooked[$existing->booked_on->toDateString()] = true;
        }

        $booked = 0;

        foreach ($schedule->dueUntil($limit) as $date) {
            $bookedOn = CarbonImmutable::instance($date);

            if (array_key_exists($bookedOn->toDateString(), $alreadyBooked)) {
                continue;
            }

            if ($this->book($rule, $creator, $sharedAccount, $bookedOn)) {
                ++$booked;
            }
        }

        return $booked;
    }

    private function book(RecurringTransaction $rule, User $creator, SharedAccount $sharedAccount, CarbonImmutable $bookedOn): bool
    {
        try {
            $this->createPotMovement->handleRecurring($rule, $creator, $sharedAccount, $this->accountFor($rule, $creator, $sharedAccount), $bookedOn);
        } catch (UniqueConstraintViolationException) {
            return false;
        } catch (PotNotActive) {
            $this->logger->warning('Skipped pot movement: the pot is off.', [
                'recurring_transaction_id' => $rule->id,
                'booked_on' => $bookedOn->toDateString(),
            ]);

            return false;
        }

        return true;
    }

    /**
     * An archived account blocks new bookings, so the movement goes to the member's current target account (VER-05).
     */
    private function accountFor(RecurringTransaction $rule, User $creator, SharedAccount $sharedAccount): Account
    {
        $account = $rule->account;

        return $account !== null && $account->archived_at === null
            ? $account
            : $this->targetAccount->handle($creator, $sharedAccount);
    }
}
