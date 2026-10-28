<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Actions\Ledger\GenerateRecurringTransactionsAction;
use App\Console\Commands\GenerateRecurringTransactions;
use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(GenerateRecurringTransactions::class)]
#[CoversClass(GenerateRecurringTransactionsAction::class)]
final class GenerateRecurringTransactionsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_it_books_a_due_occurrence_for_the_owner_and_links_the_rule(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        $rule = RecurringTransaction::factory()->createOne([
            'type' => TransactionType::Income,
            'amount_cents' => 12_345,
            'description' => 'Rent',
            'start_on' => '2026-03-10',
        ]);

        self::assertSame(0, Artisan::call('ledger:generate-recurring'));

        $transaction = Transaction::query()->sole();
        self::assertSame($rule->id, $transaction->recurring_transaction_id);
        self::assertSame($rule->user_id, $transaction->user_id);
        self::assertSame($rule->account_id, $transaction->account_id);
        self::assertSame($rule->category_id, $transaction->category_id);
        self::assertSame(TransactionType::Income, $transaction->type);
        self::assertSame(12_345, $transaction->amount_cents);
        self::assertSame('Rent', $transaction->description);
        self::assertSame('2026-03-10', $transaction->booked_on->toDateString());
    }

    public function test_it_uses_the_berlin_date_as_today(): void
    {
        Date::setTestNow('2026-03-09 23:30:00');
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-03-10']);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(['2026-03-10'], $this->bookedDates($rule));
    }

    public function test_it_books_nothing_before_the_start_date(): void
    {
        Date::setTestNow('2026-03-09 10:00:00');
        RecurringTransaction::factory()->createOne(['start_on' => '2026-03-10']);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(0, Transaction::query()->count());
    }

    public function test_rerun_creates_no_duplicates(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-01-10']);

        Artisan::call('ledger:generate-recurring');
        Artisan::call('ledger:generate-recurring');

        self::assertSame(['2026-01-10', '2026-02-10', '2026-03-10'], $this->bookedDates($rule));
    }

    public function test_it_catches_up_three_missed_months(): void
    {
        Date::setTestNow('2026-01-10 10:00:00');
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-01-10']);
        Artisan::call('ledger:generate-recurring');

        Date::setTestNow('2026-04-12 10:00:00');
        Artisan::call('ledger:generate-recurring');

        self::assertSame(['2026-01-10', '2026-02-10', '2026-03-10', '2026-04-10'], $this->bookedDates($rule));
    }

    public function test_it_respects_the_end_date(): void
    {
        Date::setTestNow('2026-06-01 10:00:00');
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-01-15', 'end_on' => '2026-03-20']);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(['2026-01-15', '2026-02-15', '2026-03-15'], $this->bookedDates($rule));
    }

    public function test_it_books_yearly_rules_with_leap_day_fallback(): void
    {
        Date::setTestNow('2026-03-01 10:00:00');
        $rule = RecurringTransaction::factory()->createOne(['interval' => RecurrenceInterval::Yearly, 'start_on' => '2024-02-29']);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(['2024-02-29', '2025-02-28', '2026-02-28'], $this->bookedDates($rule));
    }

    public function test_it_skips_archived_accounts_and_still_books_other_rules(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        $archived = RecurringTransaction::factory()->createOne(['start_on' => '2026-03-10']);
        Account::query()->whereKey($archived->account_id)->update(['archived_at' => Date::now()]);
        $active = RecurringTransaction::factory()->createOne(['start_on' => '2026-03-10']);

        self::assertSame(0, Artisan::call('ledger:generate-recurring'));

        self::assertSame([], $this->bookedDates($archived));
        self::assertSame(['2026-03-10'], $this->bookedDates($active));
    }

    public function test_database_rejects_a_second_booking_of_the_same_occurrence(): void
    {
        $rule = RecurringTransaction::factory()->createOne();
        $first = Transaction::factory()->createOne(['booked_on' => '2026-03-10']);
        $first->forceFill(['recurring_transaction_id' => $rule->id])->save();
        $second = Transaction::factory()->createOne(['booked_on' => '2026-03-10']);

        $this->expectException(QueryException::class);

        $second->forceFill(['recurring_transaction_id' => $rule->id])->save();
    }

    public function test_deleting_the_rule_keeps_generated_transactions(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-03-10']);
        Artisan::call('ledger:generate-recurring');

        $rule->delete();

        $transaction = Transaction::query()->sole();
        self::assertNull($transaction->recurring_transaction_id);
    }

    public function test_it_is_scheduled_daily_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(static fn(ScheduledEvent $e): bool => str_contains((string) $e->command, 'ledger:generate-recurring'));

        self::assertInstanceOf(ScheduledEvent::class, $event);
        self::assertSame('5 0 * * *', $event->expression);
        self::assertSame('Europe/Berlin', $event->timezone);
        self::assertTrue($event->withoutOverlapping);
    }

    /**
     * @return list<string>
     */
    private function bookedDates(RecurringTransaction $rule): array
    {
        $dates = [];

        foreach (Transaction::query()->where('recurring_transaction_id', $rule->id)->orderBy('booked_on')->get() as $transaction) {
            $dates[] = $transaction->booked_on->toDateString();
        }

        return $dates;
    }
}
