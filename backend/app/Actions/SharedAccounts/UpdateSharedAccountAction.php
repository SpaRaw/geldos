<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BankAccountRulesRunning;
use App\Models\SharedAccount;
use Illuminate\Database\DatabaseManager;

final readonly class UpdateSharedAccountAction
{
    public function __construct(
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private EnsureNoMovementRuleRunning $noRuleRunning,
    ) {}

    /**
     * GEM-23: the bank account switch goes off only when no Einzahlung or Auszahlung rule runs.
     *
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws BankAccountRulesRunning
     */
    public function handle(SharedAccount $sharedAccount, array $changes): SharedAccount
    {
        return $this->database->transaction(function () use ($sharedAccount, $changes): SharedAccount {
            $this->lock->handle($sharedAccount->id);

            if (($changes['has_bank_account'] ?? null) === false) {
                $this->noRuleRunning->handle($sharedAccount->id);
            }

            $sharedAccount->update($changes);

            return $sharedAccount->load(['members', 'cards.holder']);
        });
    }
}
