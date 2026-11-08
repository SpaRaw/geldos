<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use App\Models\SharedPot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;

final readonly class ComputePotBalanceAction
{
    /**
     * The only pot balance formula: opening balance plus income minus expenses paid by the pot (GEM-16).
     *
     * @throws MoneyOverflow
     */
    public function handle(SharedPot $pot): Money
    {
        $entries = DB::table('shared_transactions')
            ->where('shared_account_id', $pot->shared_account_id)
            ->where('paid_from_pot', true)
            ->selectRaw('SUM(CASE WHEN type = ? THEN amount_cents ELSE -amount_cents END) as cents', [TransactionType::Income->value])
            ->value('cents');

        return Money::ofCents($pot->opening_balance_cents)
            ->plus(Money::ofCents(new Fluent(['cents' => $entries])->integer('cents')));
    }
}
