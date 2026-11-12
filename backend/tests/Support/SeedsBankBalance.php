<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\SharedAccounts\PotMovementKind;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\User;

/**
 * Gives a shared account a bank balance without going through the API (GEM-23 has no opening balance).
 */
trait SeedsBankBalance
{
    private function seedBankBalance(SharedAccount $shared, User $booker, int $cents): void
    {
        if ($cents === 0) {
            return;
        }

        $movement = new SharedPotMovement([
            'kind' => $cents > 0 ? PotMovementKind::Contribution : PotMovementKind::Payout,
            'amount_cents' => abs($cents),
            'booked_on' => '2026-04-01',
        ]);
        $movement->shared_account_id = $shared->id;
        $movement->user_id = $booker->id;
        $movement->account_id = Account::factory()->for($booker)->createOne()->id;
        $movement->save();
    }
}
