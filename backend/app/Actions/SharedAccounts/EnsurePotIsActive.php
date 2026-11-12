<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedAccount;

final readonly class EnsurePotIsActive
{
    /**
     * GEM-32: Einzahlungen and Auszahlungen are booked and changed only while the shared bank account switch is on.
     * The caller holds the shared account lock, so a switch-off cannot slip in between.
     *
     * @throws PotNotActive
     */
    public function handle(int $sharedAccountId): void
    {
        $on = SharedAccount::query()
            ->whereKey($sharedAccountId)
            ->where('has_bank_account', true)
            ->exists();

        if (! $on) {
            throw PotNotActive::create();
        }
    }
}
