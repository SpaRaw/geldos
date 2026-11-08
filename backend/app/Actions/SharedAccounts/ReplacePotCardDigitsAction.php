<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\PotSummary;
use App\Models\SharedAccount;
use Illuminate\Database\DatabaseManager;

final readonly class ReplacePotCardDigitsAction
{
    public function __construct(
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private EnsurePotIsActive $activePot,
        private ShowSharedPotAction $showPot,
    ) {}

    /**
     * GEM-22: replaces the whole list. They stay when the pot is switched off, and show again once it is back on.
     *
     * @param list<string> $digits
     *
     * @throws MoneyOverflow
     * @throws PotNotActive
     */
    public function handle(SharedAccount $sharedAccount, array $digits): PotSummary
    {
        return $this->database->transaction(function () use ($sharedAccount, $digits): PotSummary {
            $this->lock->handle($sharedAccount->id);
            $this->activePot->handle($sharedAccount->id);

            $pot = $sharedAccount->pot()->firstOrFail();
            $pot->cardDigits()->delete();
            $pot->cardDigits()->createMany(array_map(static fn(string $d): array => ['digits' => $d], $digits));

            return $this->showPot->handle($sharedAccount);
        });
    }
}
