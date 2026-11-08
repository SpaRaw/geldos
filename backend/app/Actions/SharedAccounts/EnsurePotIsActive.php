<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedPot;

final readonly class EnsurePotIsActive
{
    /**
     * GEM-17: pot entries are booked and changed only while the pot is active, so an inactive pot stays at zero.
     * The caller holds the shared account lock, so a deactivation cannot slip in between.
     *
     * @throws PotNotActive
     */
    public function handle(int $sharedAccountId): void
    {
        $active = SharedPot::query()
            ->where('shared_account_id', $sharedAccountId)
            ->whereNull('deactivated_at')
            ->exists();

        if (! $active) {
            throw PotNotActive::create();
        }
    }
}
