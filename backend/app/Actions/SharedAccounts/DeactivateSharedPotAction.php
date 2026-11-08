<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\Exceptions\PotBalanceNotZero;
use App\Domain\SharedAccounts\Exceptions\PotHasRunningRules;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedPot;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\DB;

final readonly class DeactivateSharedPotAction
{
    public function __construct(
        private DatabaseManager $database,
        private ComputePotBalanceAction $computeBalance,
        private LockSharedAccount $lock,
    ) {}

    /**
     * GEM-16: only at a zero balance. The row and its bookings stay. A running pot rule blocks it too: the generator
     * catches up, so reactivating later would book every missed occurrence at once.
     *
     * @throws MoneyOverflow
     * @throws PotBalanceNotZero
     * @throws PotHasRunningRules
     * @throws PotNotActive
     */
    public function handle(SharedAccount $sharedAccount): void
    {
        $this->database->transaction(function () use ($sharedAccount): void {
            $this->lock->handle($sharedAccount->id);

            $pot = SharedPot::query()->where('shared_account_id', $sharedAccount->id)->first();

            if ($pot === null || ! $pot->isActive()) {
                throw PotNotActive::create();
            }

            if ($this->hasRunningRule($sharedAccount->id)) {
                throw PotHasRunningRules::create();
            }

            $balance = $this->computeBalance->handle($pot);

            if (! $balance->isZero()) {
                throw PotBalanceNotZero::withBalance($balance->cents());
            }

            $pot->deactivated_at = now()->toImmutable();
            $pot->save();
        });
    }

    /**
     * A rule whose creator left no longer books, so it does not count.
     */
    private function hasRunningRule(int $sharedAccountId): bool
    {
        $today = CarbonImmutable::now('Europe/Berlin')->toDateString();

        return RecurringTransaction::query()
            ->where('shared_account_id', $sharedAccountId)
            ->where(static fn(Builder $rule): Builder => $rule->where('paid_from_pot', true)->orWhereNotNull('pot_movement_kind'))
            ->whereIn('user_id', DB::table('shared_account_members')->where('shared_account_id', $sharedAccountId)->select('user_id'))
            ->where(static fn(Builder $rule): Builder => $rule->whereNull('end_on')->orWhereDate('end_on', '>=', $today))
            ->exists();
    }
}
