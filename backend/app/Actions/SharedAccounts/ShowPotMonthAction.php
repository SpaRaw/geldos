<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\SharedAccounts\PotMovementKind;
use App\Models\SharedAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;

final readonly class ShowPotMonthAction
{
    /**
     * GEM-19: what every current member, and every former member with movements that month, paid in and out.
     *
     * @return list<array{user_id: int, contribution_cents: int, payout_cents: int}> sorted by user id
     */
    public function handle(SharedAccount $sharedAccount, CarbonImmutable $month): array
    {
        $totals = [];

        foreach ($sharedAccount->members()->get() as $member) {
            $totals[$member->id] = ['user_id' => $member->id, 'contribution_cents' => 0, 'payout_cents' => 0];
        }

        $rows = DB::table('shared_pot_movements')
            ->join('shared_pots', 'shared_pots.id', '=', 'shared_pot_movements.shared_pot_id')
            ->where('shared_pots.shared_account_id', $sharedAccount->id)
            ->where('shared_pot_movements.booked_on', '>=', $month->startOfMonth()->toDateString())
            ->where('shared_pot_movements.booked_on', '<', $month->endOfMonth()->addDay()->toDateString())
            ->groupBy('shared_pot_movements.user_id', 'shared_pot_movements.kind')
            ->selectRaw('shared_pot_movements.user_id as user_id, shared_pot_movements.kind as kind, SUM(shared_pot_movements.amount_cents) as cents')
            ->get();

        foreach ($rows as $row) {
            $columns = new Fluent((array) $row);
            $userId = $columns->integer('user_id');
            $key = $columns->string('kind')->toString() === PotMovementKind::Contribution->value ? 'contribution_cents' : 'payout_cents';
            $totals[$userId] ??= ['user_id' => $userId, 'contribution_cents' => 0, 'payout_cents' => 0];
            $totals[$userId][$key] = $columns->integer('cents');
        }

        ksort($totals);

        return array_values($totals);
    }
}
