<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\PotSummary;
use App\Models\SharedAccount;
use App\Models\SharedPot;

final readonly class ShowSharedPotAction
{
    public function __construct(private ComputePotBalanceAction $computeBalance) {}

    /**
     * @throws MoneyOverflow
     */
    public function handle(SharedAccount $sharedAccount): PotSummary
    {
        $pot = SharedPot::query()->where('shared_account_id', $sharedAccount->id)->first();

        if ($pot === null || ! $pot->isActive()) {
            return PotSummary::inactive();
        }

        return new PotSummary(true, $this->computeBalance->handle($pot), $pot->sortedCardDigits());
    }
}
