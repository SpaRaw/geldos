<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Models\SharedPot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;

final readonly class ComputePotBalanceAction
{
    /**
     * The only pot balance formula (GEM-16): opening balance plus contributions minus payouts plus income minus expenses.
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

        $movements = DB::table('shared_pot_movements')
            ->where('shared_pot_id', $pot->id)
            ->selectRaw('SUM(CASE WHEN kind = ? THEN amount_cents ELSE -amount_cents END) as cents', [PotMovementKind::Contribution->value])
            ->value('cents');

        return Money::ofCents($pot->opening_balance_cents)
            ->plus(Money::ofCents(new Fluent(['cents' => $entries])->integer('cents')))
            ->plus(Money::ofCents(new Fluent(['cents' => $movements])->integer('cents')));
    }
}
