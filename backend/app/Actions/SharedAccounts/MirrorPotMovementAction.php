<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\PotMovementKind;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\Transaction;
use App\Models\User;

/**
 * VER-07: the private account shows a contribution as expense and a payout as income, linked to the movement.
 */
final readonly class MirrorPotMovementAction
{
    /**
     * Creates the private row or brings it in line with the movement. Call it inside the movement's transaction.
     */
    public function handle(SharedPotMovement $movement, User $owner, SharedAccount $sharedAccount): void
    {
        $mirror = Transaction::query()->where('shared_pot_movement_id', $movement->id)->first() ?? new Transaction();

        $mirror->shared_pot_movement_id = $movement->id;
        $mirror->fill([
            'type' => $movement->kind->privateType(),
            'amount_cents' => $movement->amount_cents,
            'booked_on' => $movement->booked_on,
            'description' => $movement->description ?? $this->defaultDescription($movement->kind, $owner, $sharedAccount),
        ]);
        $mirror->user_id = $owner->id;
        $mirror->account_id = $movement->account_id;
        $mirror->save();
    }

    private function defaultDescription(PotMovementKind $kind, User $owner, SharedAccount $sharedAccount): string
    {
        $key = $kind === PotMovementKind::Contribution ? 'shared_accounts.pot_contribution_description' : 'shared_accounts.pot_payout_description';

        return trans()->string($key, ['name' => $sharedAccount->name], $owner->preferredLocale());
    }
}
