<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Shared\Money;
use App\Models\SharedAccount;

final readonly class ComputePotBalanceAction
{
    /**
     * The only bank balance formula (GEM-23): Einzahlungen minus Auszahlungen, minus what the
     * shared account paid itself (GEM-25), no opening balance. Always reads the
     * database, so a model loaded earlier cannot hand back a stale value.
     */
    public function handle(SharedAccount $sharedAccount): Money
    {
        $fresh = SharedAccount::query()->withBankBalance()->findOrFail($sharedAccount->id);

        return Money::ofCents($fresh->bankBalanceCents());
    }
}
