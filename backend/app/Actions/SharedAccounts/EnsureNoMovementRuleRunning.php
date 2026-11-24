<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\BankAccountRulesRunning;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Models\RecurringTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class EnsureNoMovementRuleRunning
{
    /**
     * GEM-23, GEM-32: the switch goes off only when no Einzahlung, Auszahlung or rule paid by the shared account runs. The generator catches up, so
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
            ->where(static fn(Builder $kind): Builder => $kind->whereNotNull('pot_movement_kind')->orWhereIn('payment_method', SharedPaymentMethod::paidBySharedValues()))
            ->whereIn('user_id', DB::table('shared_account_members')->where('shared_account_id', $sharedAccountId)->select('user_id'))
            ->where(static fn(Builder $rule): Builder => $rule->whereNull('end_on')->orWhereDate('end_on', '>=', $today))
            ->exists();

        if ($running) {
            throw BankAccountRulesRunning::create();
        }
    }
}
