<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class ClosedBookColumnsTest extends TestCase
{
    use RefreshDatabase;

    private const int OPEN = 0;

    private const string MIGRATION = 'database/migrations/2026_11_10_090000_close_shared_book_on_settlement.php';

    public function test_a_new_booking_is_in_the_open_book(): void
    {
        $booking = SharedTransaction::factory()->createOne()->refresh();

        self::assertNull($booking->settlement_id);
        self::assertFalse($booking->isClosed());
    }

    public function test_account_and_settlement_are_indexed_together(): void
    {
        $columnSets = array_map(static fn(array $index): array => $index['columns'], Schema::getIndexes('shared_transactions'));

        self::assertContains(['shared_account_id', 'settlement_id'], $columnSets);
    }

    public function test_a_member_belongs_once_to_a_closed_book(): void
    {
        $settlement = $this->settlement(SharedAccount::factory()->createOne(), '2026-10-01 10:00:00');
        $user = User::factory()->createOne();
        DB::table('settlement_members')->insert(['settlement_id' => $settlement, 'user_id' => $user->id]);

        $this->expectException(QueryException::class);

        DB::table('settlement_members')->insert(['settlement_id' => $settlement, 'user_id' => $user->id]);
    }

    public function test_the_latest_settlement_takes_every_older_booking_and_later_ones_stay_open(): void
    {
        $this->rollback();
        $shared = SharedAccount::factory()->createOne();
        $other = SharedAccount::factory()->createOne();
        $first = $this->settlement($shared, '2026-10-01 10:00:00');
        $latest = $this->settlement($shared, '2026-10-10 10:00:00');
        $beforeFirst = $this->booking($shared, '2026-09-30 08:00:00');
        $between = $this->booking($shared, '2026-10-05 08:00:00');
        $atLatest = $this->booking($shared, '2026-10-10 10:00:00');
        $afterLatest = $this->booking($shared, '2026-10-11 08:00:00');
        $foreign = $this->booking($other, '2026-09-01 08:00:00');

        self::assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRATION]));

        self::assertSame($latest, $this->settlementOf($beforeFirst));
        self::assertSame($latest, $this->settlementOf($between));
        self::assertSame($latest, $this->settlementOf($atLatest));
        self::assertSame(self::OPEN, $this->settlementOf($afterLatest));
        self::assertSame(self::OPEN, $this->settlementOf($foreign));
        self::assertNotSame($first, $this->settlementOf($beforeFirst));
    }

    public function test_every_old_settlement_gets_the_current_members_as_its_snapshot(): void
    {
        $this->rollback();
        $shared = SharedAccount::factory()->createOne();
        $first = $this->settlement($shared, '2026-10-01 10:00:00');
        $latest = $this->settlement($shared, '2026-10-10 10:00:00');
        $members = User::factory()->count(2)->create();

        foreach ($members as $member) {
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        self::assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRATION]));

        $expected = $members->pluck('id')->sort()->values()->all();

        foreach ([$first, $latest] as $settlement) {
            self::assertEquals(
                $expected,
                DB::table('settlement_members')->where('settlement_id', $settlement)->orderBy('user_id')->pluck('user_id')->all(),
            );
        }
    }

    public function test_the_migration_is_reversible(): void
    {
        $this->rollback();

        self::assertFalse(Schema::hasTable('settlement_members'));
        self::assertFalse(Schema::hasColumn('shared_transactions', 'settlement_id'));

        self::assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRATION]));

        self::assertTrue(Schema::hasTable('settlement_members'));
        self::assertTrue(Schema::hasColumn('shared_transactions', 'settlement_id'));
    }

    private function rollback(): void
    {
        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]));
    }

    private function settlement(SharedAccount $shared, string $createdAt): int
    {
        return DB::table('settlements')->insertGetId(['shared_account_id' => $shared->id, 'created_at' => $createdAt]);
    }

    private function booking(SharedAccount $shared, string $createdAt): int
    {
        return SharedTransaction::factory()->createOne(['shared_account_id' => $shared->id, 'created_at' => $createdAt])->id;
    }

    /**
     * @return int the settlement id, or `OPEN` while the booking is in the open book
     */
    private function settlementOf(int $bookingId): int
    {
        return SharedTransaction::query()->findOrFail($bookingId)->settlement_id ?? self::OPEN;
    }
}
