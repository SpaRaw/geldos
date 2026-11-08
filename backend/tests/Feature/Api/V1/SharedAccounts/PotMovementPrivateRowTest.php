<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Http\Resources\Api\V1\Ledger\TransactionResource;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * VER-07: the private row of a movement knows its group, so the account list can link there.
 */
#[CoversClass(TransactionResource::class)]
#[CoversClass(Transaction::class)]
final class PotMovementPrivateRowTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_private_row_names_its_shared_account(): void
    {
        [$me, $shared, $main] = $this->member();
        $this->book($me, $shared);

        $this->actingAs($me)->getJson("/api/v1/accounts/{$main->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.shared_account_id', $shared->id);
    }

    public function test_listing_runs_no_query_per_row(): void
    {
        [$me, $shared, $main] = $this->member();
        $this->book($me, $shared);
        $once = $this->countSelects($me, $main);
        $this->book($me, $shared);
        $this->book($me, $shared);

        self::assertSame($once, $this->countSelects($me, $main));
    }

    private function countSelects(User $viewer, Account $account): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($viewer)->getJson("/api/v1/accounts/{$account->id}/transactions")->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    private function book(User $booker, SharedAccount $shared): void
    {
        $this->actingAs($booker)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", [
            'kind' => 'contribution',
            'amount_cents' => 1_000,
            'booked_on' => '2026-05-01',
        ])->assertCreated();
    }

    /**
     * @return array{User, SharedAccount, Account}
     */
    private function member(): array
    {
        $me = User::factory()->createOne();
        $main = Account::factory()->main()->for($me)->createOne();
        $shared = SharedAccount::factory()->createOne();
        $shared->members()->attach($me->id, ['joined_at' => now()]);
        $shared->pot()->create(['opening_balance_cents' => 0]);

        return [$me, $shared, $main];
    }
}
