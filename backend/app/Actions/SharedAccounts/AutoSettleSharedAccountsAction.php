<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\NothingToSettle;
use App\Domain\SharedAccounts\Exceptions\OpenSettlementPayments;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Domain\SharedAccounts\SettlementMode;
use App\Models\Settlement;
use App\Models\SharedAccount;
use App\Notifications\SettlementCalculated;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Notification;
use Psr\Log\LoggerInterface;

final readonly class AutoSettleSharedAccountsAction
{
    public function __construct(
        private DatabaseManager $database,
        private StoreSettlementAction $storeSettlement,
        private LoggerInterface $logger,
    ) {}

    /**
     * Settles every automatic-mode account that has non-zero nets, no open payments and no automatic
     * settlement yet in the month of `$now` (GEM-08). Safe to re-run. An account whose ledger does not
     * add up is logged and skipped so it cannot block the others.
     *
     * @return int number of accounts settled
     */
    public function handle(CarbonImmutable $now): int
    {
        $monthStart = $now->startOfMonth()->utc();
        $settled = 0;

        $accounts = SharedAccount::query()
            ->where('settlement_mode', SettlementMode::Automatic)
            ->lazyById();

        foreach ($accounts as $account) {
            if ($this->settle($account, $monthStart)) {
                ++$settled;
            }
        }

        return $settled;
    }

    private function settle(SharedAccount $account, CarbonImmutable $monthStart): bool
    {
        try {
            $created = $this->database->transaction(function () use ($account, $monthStart): bool {
                SharedAccount::query()->whereKey($account->id)->lockForUpdate()->sole();

                if ($this->alreadySettledSince($account, $monthStart)) {
                    return false;
                }

                $this->storeSettlement->handle($account, new Settlement());

                return true;
            });
        } catch (NothingToSettle|OpenSettlementPayments) {
            return false;
        } catch (UnbalancedLedger $unbalanced) {
            $this->logger->warning('Skipped automatic settlement: ledger is unbalanced.', [
                'shared_account_id' => $account->id,
                'reason' => $unbalanced->getMessage(),
            ]);

            return false;
        }

        if ($created) {
            Notification::send($account->members()->get(), new SettlementCalculated($account->id, $account->name));
        }

        return $created;
    }

    private function alreadySettledSince(SharedAccount $account, CarbonImmutable $monthStart): bool
    {
        return Settlement::query()
            ->where('shared_account_id', $account->id)
            ->whereNull('triggered_by')
            ->where('created_at', '>=', $monthStart)
            ->exists();
    }
}
