<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Actions\Ledger\GenerateSharedRecurringTransactionsAction;
use App\Actions\SharedAccounts\CreateRecurringSharedTransactionAction;
use App\Actions\SharedAccounts\PersistSharedTransaction;
use App\Console\Commands\GenerateRecurringTransactions;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitMode;
use App\Domain\SharedAccounts\SplitParticipant;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\SharedTransactionAdded;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(CreateRecurringSharedTransactionAction::class)]
#[CoversClass(PersistSharedTransaction::class)]
#[CoversClass(GenerateRecurringTransactions::class)]
#[CoversClass(GenerateSharedRecurringTransactionsAction::class)]
final class GenerateSharedRecurringTransactionsCommandTest extends TestCase
{
    use RefreshDatabase;

    private const int SELECTS_PER_OCCURRENCE = 5;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_it_books_a_shared_transaction_with_shares_and_mirror_once(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->rule($me, $anna, $shared, ['amount_cents' => 10_001, 'description' => 'Rent', 'start_on' => '2026-03-10'], [$me, $anna]);

        self::assertSame(0, Artisan::call('ledger:generate-recurring'));
        Artisan::call('ledger:generate-recurring');

        $booked = SharedTransaction::query()->with('shares')->sole();
        self::assertSame($rule->id, $booked->recurring_transaction_id);
        self::assertSame($shared->id, $booked->shared_account_id);
        self::assertSame($me->id, $booked->created_by);
        self::assertSame($anna->id, $booked->paid_by);
        self::assertSame(10_001, $booked->amount_cents);
        self::assertSame('Rent', $booked->description);
        self::assertSame('2026-03-10', $booked->booked_on->toDateString());
        self::assertSame([5_001, 5_000], $booked->shares->pluck('share_cents')->all());

        $mirror = Transaction::query()->sole();
        self::assertSame($booked->id, $mirror->shared_transaction_id);
        self::assertSame($anna->id, $mirror->user_id);
        self::assertSame(10_001, $mirror->amount_cents);
    }

    public function test_it_notifies_affected_members_but_not_the_creator(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        Notification::fake();
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $anna, $shared, ['start_on' => '2026-03-10'], [$me, $anna]);

        Artisan::call('ledger:generate-recurring');

        Notification::assertSentTo($anna, SharedTransactionAdded::class);
        Notification::assertNotSentTo($me, SharedTransactionAdded::class);
    }

    public function test_query_count_grows_by_a_fixed_cost_per_occurrence_and_never_by_users_or_categories(): void
    {
        Date::setTestNow('2026-06-01 10:00:00');
        $one = $this->selectsWhileGenerating('2026-05-15');
        $four = $this->selectsWhileGenerating('2026-02-15');

        self::assertSame(4, SharedTransaction::query()->count() - 1);
        self::assertSame(self::SELECTS_PER_OCCURRENCE * 3, count($four) - count($one));

        foreach (['users', 'categories'] as $table) {
            self::assertSame($this->selectsFrom($one, $table), $this->selectsFrom($four, $table), $table);
        }
    }

    public function test_it_skips_and_logs_when_the_payer_user_was_deleted(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->rule($me, $anna, $shared, ['start_on' => '2026-03-10'], [$me, $anna]);
        $anna->delete();
        $this->expectWarnings();

        self::assertSame(0, Artisan::call('ledger:generate-recurring'));

        self::assertNull($rule->refresh()->paid_by);
        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_it_catches_up_missed_months_and_respects_the_end_date(): void
    {
        Date::setTestNow('2026-06-01 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $anna, $shared, ['start_on' => '2026-01-15', 'end_on' => '2026-03-20'], [$me, $anna]);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(
            ['2026-01-15', '2026-02-15', '2026-03-15'],
            SharedTransaction::query()->orderBy('booked_on')->get()->map(static fn(SharedTransaction $t): string => $t->booked_on->toDateString())->all(),
        );
    }

    public function test_it_does_not_book_before_the_start_date(): void
    {
        Date::setTestNow('2026-03-09 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $anna, $shared, ['start_on' => '2026-03-10'], [$me, $anna]);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_it_skips_and_logs_when_the_payer_left_but_books_other_rules(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $broken = $this->rule($me, $anna, $shared, ['start_on' => '2026-03-10'], [$me, $anna]);
        $healthy = $this->rule($me, $me, $shared, ['start_on' => '2026-03-10'], [$me]);
        $shared->members()->detach($anna->id);
        $this->expectWarnings();

        self::assertSame(0, Artisan::call('ledger:generate-recurring'));

        self::assertSame(0, SharedTransaction::query()->where('recurring_transaction_id', $broken->id)->count());
        self::assertSame(1, SharedTransaction::query()->where('recurring_transaction_id', $healthy->id)->count());
    }

    public function test_it_skips_and_logs_when_the_creator_left(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->rule($me, $anna, $shared, ['start_on' => '2026-03-10'], [$me, $anna]);
        $shared->members()->detach($me->id);
        $this->expectWarnings();

        self::assertSame(0, Artisan::call('ledger:generate-recurring'));

        self::assertSame(0, SharedTransaction::query()->where('recurring_transaction_id', $rule->id)->count());
    }

    public function test_it_skips_and_logs_a_split_that_no_longer_adds_up(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $rule = RecurringTransaction::factory()
            ->forShared($shared, $anna, new Split(SplitMode::Absolute, [new SplitParticipant($me->id, 100), new SplitParticipant($anna->id, 100)]))
            ->createOne(['user_id' => $me->id, 'amount_cents' => 5_000, 'start_on' => '2026-03-10']);
        $this->expectWarnings();

        self::assertSame(0, Artisan::call('ledger:generate-recurring'));

        self::assertSame(0, SharedTransaction::query()->where('recurring_transaction_id', $rule->id)->count());
    }

    public function test_database_rejects_a_second_booking_of_the_same_occurrence(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->rule($me, $anna, $shared, [], [$me, $anna]);
        SharedTransaction::factory()->createOne(['shared_account_id' => $shared->id, 'created_by' => $me->id, 'recurring_transaction_id' => $rule->id, 'booked_on' => '2026-03-10']);

        $this->expectException(QueryException::class);

        SharedTransaction::factory()->createOne(['shared_account_id' => $shared->id, 'created_by' => $me->id, 'recurring_transaction_id' => $rule->id, 'booked_on' => '2026-03-10']);
    }

    public function test_a_second_run_books_nothing_more(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $anna, $shared, ['start_on' => '2026-03-10'], [$me, $anna]);

        Artisan::call('ledger:generate-recurring');
        Artisan::call('ledger:generate-recurring');

        self::assertSame(1, SharedTransaction::query()->count());
        self::assertSame(1, Transaction::query()->count());
    }

    public function test_deleting_the_rule_keeps_booked_shared_transactions(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->rule($me, $anna, $shared, ['start_on' => '2026-03-10'], [$me, $anna]);
        Artisan::call('ledger:generate-recurring');

        $rule->delete();

        self::assertNull(SharedTransaction::query()->sole()->recurring_transaction_id);
    }

    /**
     * @return list<string>
     */
    private function selectsWhileGenerating(string $startOn): array
    {
        RecurringTransaction::query()->delete();
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $anna, $shared, ['start_on' => $startOn], [$me, $anna]);
        DB::flushQueryLog();
        DB::enableQueryLog();

        Artisan::call('ledger:generate-recurring');

        $selects = array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            static fn(string $sql): bool => str_starts_with($sql, 'select'),
        ));
        DB::disableQueryLog();

        return $selects;
    }

    /**
     * @param list<string> $selects
     */
    private function selectsFrom(array $selects, string $table): int
    {
        return count(array_filter($selects, static fn(string $sql): bool => preg_match('/^select (?:(?!\bfrom\b).)*\bfrom [`"]' . $table . '[`"]/', $sql) === 1));
    }

    /**
     * @param array<model-property<RecurringTransaction>, mixed> $attributes
     * @param list<User> $members
     */
    private function rule(User $creator, User $payer, SharedAccount $shared, array $attributes, array $members): RecurringTransaction
    {
        return RecurringTransaction::factory()
            ->forShared($shared, $payer, new Split(SplitMode::Equal, array_map(
                static fn(User $member): SplitParticipant => SplitParticipant::equalShare($member->id),
                array_values(array_unique($members, SORT_REGULAR)),
            )))
            ->createOne(['user_id' => $creator->id, ...$attributes]);
    }

    private function expectWarnings(): void
    {
        $this->mock(LoggerInterface::class, static function (MockInterface $logger): void {
            $logger->shouldIgnoreMissing();
            $logger->shouldReceive('warning')->once();
        });
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$me, $anna, $shared];
    }
}
