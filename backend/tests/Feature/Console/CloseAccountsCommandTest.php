<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Actions\Ledger\CloseAccountBooksAction;
use App\Console\Commands\CloseAccounts;
use App\Domain\Ledger\TransactionType;
use App\Models\Account;
use App\Models\AccountClosing;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(CloseAccounts::class)]
#[CoversClass(CloseAccountBooksAction::class)]
#[CoversClass(AccountClosing::class)]
final class CloseAccountsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_it_closes_the_account_stores_the_balance_and_assigns_rows_before_the_boundary(): void
    {
        $this->travelToBerlin('2026-12-01 00:15:00');
        $account = Account::factory()->createOne(['opening_balance_cents' => 10_000]);
        $income = $this->row($account, TransactionType::Income, 5_000, '2026-11-30 22:00:00');
        $expense = $this->row($account, TransactionType::Expense, 1_250, '2026-11-15 10:00:00');
        // 2026-11-30 23:30 UTC is 2026-12-01 00:30 Berlin: after the boundary.
        $late = $this->row($account, TransactionType::Expense, 100, '2026-11-30 23:30:00');

        self::assertSame(0, Artisan::call('ledger:close-accounts'));

        $closing = AccountClosing::query()->sole();
        self::assertSame($account->id, $closing->account_id);
        self::assertSame('2026-11-01', $closing->period);
        self::assertSame(10_000 + 5_000 - 1_250 - 100, $closing->balance_cents);
        self::assertSame($closing->id, $income->refresh()->account_closing_id);
        self::assertSame($closing->id, $expense->refresh()->account_closing_id);
        self::assertNull($late->refresh()->account_closing_id);
        self::assertSame("Closed 1 account(s).\n", Artisan::output());
    }

    public function test_it_closes_an_empty_book(): void
    {
        $this->travelToBerlin('2026-12-01 00:15:00');
        $account = Account::factory()->createOne(['opening_balance_cents' => 700]);

        Artisan::call('ledger:close-accounts');

        $closing = AccountClosing::query()->sole();
        self::assertSame($account->id, $closing->account_id);
        self::assertSame(700, $closing->balance_cents);
    }

    public function test_it_skips_archived_accounts_and_is_idempotent(): void
    {
        $this->travelToBerlin('2026-12-01 00:15:00');
        Account::factory()->archived()->createOne();
        Account::factory()->createOne();

        Artisan::call('ledger:close-accounts');
        Artisan::call('ledger:close-accounts');

        self::assertSame(1, AccountClosing::query()->count());
    }

    public function test_it_closes_the_next_month_on_the_next_run(): void
    {
        $this->travelToBerlin('2026-12-01 00:15:00');
        $account = Account::factory()->createOne();
        Artisan::call('ledger:close-accounts');
        $row = $this->row($account, TransactionType::Income, 300, '2026-12-20 10:00:00');

        $this->travelToBerlin('2027-01-01 00:15:00');
        Artisan::call('ledger:close-accounts');

        self::assertSame(2, AccountClosing::query()->count());
        self::assertSame(
            AccountClosing::query()->where('period', '2026-12-01')->sole()->id,
            $row->refresh()->account_closing_id,
        );
    }

    public function test_a_skipped_run_yields_one_closing_per_missed_month(): void
    {
        $account = Account::factory()->createOne();
        $october = $this->row($account, TransactionType::Income, 300, '2026-10-12 10:00:00');
        $november = $this->row($account, TransactionType::Income, 200, '2026-11-12 10:00:00');
        $december = $this->row($account, TransactionType::Income, 100, '2026-12-12 10:00:00');

        $this->travelToBerlin('2027-01-01 00:15:00');
        Artisan::call('ledger:close-accounts');

        self::assertSame(
            ['2026-10-01', '2026-11-01', '2026-12-01'],
            AccountClosing::query()->orderBy('period')->pluck('period')->all(),
        );
        self::assertSame($this->closingId('2026-10-01'), $october->refresh()->account_closing_id);
        self::assertSame($this->closingId('2026-11-01'), $november->refresh()->account_closing_id);
        self::assertSame($this->closingId('2026-12-01'), $december->refresh()->account_closing_id);
    }

    public function test_a_failing_account_is_reported_and_the_others_still_close(): void
    {
        $this->travelToBerlin('2026-12-01 00:15:00');
        $broken = Account::factory()->createOne(['opening_balance_cents' => PHP_INT_MAX]);
        Transaction::factory()->income()->createOne([
            'account_id' => $broken->id,
            'user_id' => $broken->user_id,
            'amount_cents' => 5,
            'created_at' => '2026-11-10 10:00:00',
        ]);
        $healthy = Account::factory()->createOne();
        $this->mock(ExceptionHandler::class)->shouldReceive('report')->once();

        Artisan::call('ledger:close-accounts');

        self::assertSame([$healthy->id], AccountClosing::query()->pluck('account_id')->all());
    }

    public function test_a_transfer_is_closed_on_both_sides(): void
    {
        $this->travelToBerlin('2026-12-01 00:15:00');
        $from = Account::factory()->createOne(['opening_balance_cents' => 1_000]);
        $to = Account::factory()->createOne();
        $transfer = Transaction::factory()->createOne([
            'account_id' => $from->id,
            'user_id' => $from->user_id,
            'counter_account_id' => $to->id,
            'type' => TransactionType::Transfer,
            'amount_cents' => 400,
            'category_id' => null,
            'created_at' => '2026-11-10 09:00:00',
        ]);

        Artisan::call('ledger:close-accounts');

        $transfer->refresh();
        self::assertSame(
            AccountClosing::query()->where('account_id', $from->id)->sole()->id,
            $transfer->account_closing_id,
        );
        $counter = AccountClosing::query()->where('account_id', $to->id)->sole();
        self::assertSame($counter->id, $transfer->counter_account_closing_id);
        self::assertSame(400, $counter->balance_cents);
    }

    public function test_it_is_scheduled_monthly_on_day_one_at_quarter_past_midnight_berlin_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(static fn(ScheduledEvent $e): bool => str_contains((string) $e->command, 'ledger:close-accounts'));

        self::assertInstanceOf(ScheduledEvent::class, $event);
        self::assertSame('15 0 1 * *', $event->expression);
        self::assertSame('Europe/Berlin', $event->timezone);
        self::assertTrue($event->withoutOverlapping);
    }

    private function closingId(string $period): int
    {
        return AccountClosing::query()->where('period', $period)->sole()->id;
    }

    private function travelToBerlin(string $time): void
    {
        Date::setTestNow(CarbonImmutable::parse($time, 'Europe/Berlin'));
    }

    private function row(Account $account, TransactionType $type, int $cents, string $createdAt): Transaction
    {
        return Transaction::factory()->createOne([
            'account_id' => $account->id,
            'user_id' => $account->user_id,
            'type' => $type,
            'amount_cents' => $cents,
            'created_at' => $createdAt,
        ]);
    }
}
