<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\User;
use App\Notifications\PotMovementBooked;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;

final readonly class CreatePotMovementAction
{
    public function __construct(
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private EnsurePotIsActive $activePot,
        private MirrorPotMovementAction $mirror,
    ) {}

    /**
     * GEM-18, GEM-20: books a member's contribution or payout, even if the balance goes negative. The account must be
     * the booker's own and not archived; the caller validates that. The other members hear about it (NOT-01).
     *
     * @throws PotNotActive
     */
    public function handle(
        User $booker,
        SharedAccount $sharedAccount,
        PotMovementKind $kind,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
        Account $account,
    ): SharedPotMovement {
        return $this->persist(new SharedPotMovement([
            'kind' => $kind,
            'amount_cents' => $amount->cents(),
            'booked_on' => $bookedOn,
            'description' => $description === '' ? null : $description,
        ]), $booker, $sharedAccount, $account);
    }

    /**
     * TRA-05: books one occurrence of a pot movement rule. The unique index on (recurring_transaction_id, booked_on)
     * stops a duplicate.
     *
     * @throws PotNotActive
     * @throws UniqueConstraintViolationException when the occurrence is already booked
     */
    public function handleRecurring(RecurringTransaction $rule, User $booker, SharedAccount $sharedAccount, Account $account, CarbonImmutable $bookedOn): SharedPotMovement
    {
        $draft = new SharedPotMovement([
            'kind' => $rule->pot_movement_kind,
            'amount_cents' => $rule->amount_cents,
            'booked_on' => $bookedOn,
            'description' => $rule->description,
        ]);
        $draft->recurring_transaction_id = $rule->id;

        return $this->persist($draft, $booker, $sharedAccount, $account);
    }

    /**
     * @throws PotNotActive
     */
    private function persist(SharedPotMovement $draft, User $booker, SharedAccount $sharedAccount, Account $account): SharedPotMovement
    {
        $created = $this->database->transaction(function () use ($draft, $booker, $sharedAccount, $account): SharedPotMovement {
            $this->lock->handle($sharedAccount->id);
            $this->activePot->handle($sharedAccount->id);

            $draft->shared_pot_id = $sharedAccount->pot()->firstOrFail()->id;
            $draft->user_id = $booker->id;
            $draft->account_id = $account->id;
            $draft->save();

            $this->mirror->handle($draft, $booker, $sharedAccount);

            return $draft;
        });

        $this->database->connection()->afterCommit(fn() => $this->notifyOtherMembers($booker, $sharedAccount, $created));

        return $created;
    }

    private function notifyOtherMembers(User $booker, SharedAccount $sharedAccount, SharedPotMovement $movement): void
    {
        Notification::send(
            $sharedAccount->members()->whereKeyNot($booker->id)->get(),
            new PotMovementBooked($sharedAccount->id, $sharedAccount->name, $booker->username, $movement->amount_cents, $movement->kind),
        );
    }
}
