<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\User;
use App\Notifications\PotMovementBooked;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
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
        $created = $this->database->transaction(function () use ($booker, $sharedAccount, $kind, $amount, $bookedOn, $description, $account): SharedPotMovement {
            $this->lock->handle($sharedAccount->id);
            $this->activePot->handle($sharedAccount->id);

            $movement = new SharedPotMovement([
                'kind' => $kind,
                'amount_cents' => $amount->cents(),
                'booked_on' => $bookedOn,
                'description' => $description === '' ? null : $description,
            ]);
            $movement->shared_pot_id = $sharedAccount->pot()->firstOrFail()->id;
            $movement->user_id = $booker->id;
            $movement->account_id = $account->id;
            $movement->save();

            $this->mirror->handle($movement, $booker, $sharedAccount);

            return $movement;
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
