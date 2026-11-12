<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BankAccountRulesRunning;
use App\Models\RecurringTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class EnsureNoMovementRuleRunning
{
    /**
     * GEM-23: the switch goes off only when no Einzahlung or Auszahlung rule runs. The generator catches up, so
     * switching on later would book every missed occurrence at once. A rule whose creator left no longer books, so it
     * does not count. The caller holds the shared account lock.
     *
     * @throws BankAccountRulesRunning
     */
    public function handle(int $sharedAccountId): void
    {
        $today = CarbonImmutable::now('Europe/Berlin')->toDateString();

        $running = RecurringTransaction::query()
            ->where('shared_account_id', $sharedAccountId)
            ->whereNotNull('pot_movement_kind')
            ->whereIn('user_id', DB::table('shared_account_members')->where('shared_account_id', $sharedAccountId)->select('user_id'))
            ->where(static fn(Builder $rule): Builder => $rule->whereNull('end_on')->orWhereDate('end_on', '>=', $today))
            ->exists();

        if ($running) {
            throw BankAccountRulesRunning::create();
        }
    }
}
