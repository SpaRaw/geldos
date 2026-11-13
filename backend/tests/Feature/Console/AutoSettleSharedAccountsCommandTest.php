<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Actions\SharedAccounts\AutoSettleSharedAccountsAction;
use App\Actions\SharedAccounts\StoreSettlementAction;
use App\Console\Commands\AutoSettleSharedAccounts;
use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\SettlementMode;
use App\Models\Settlement;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\SharedTransactionShare;
use App\Models\User;
use App\Notifications\SettlementCalculated;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

#[CoversClass(AutoSettleSharedAccounts::class)]
#[CoversClass(AutoSettleSharedAccountsAction::class)]
#[CoversClass(StoreSettlementAction::class)]
#[CoversClass(SettlementCalculated::class)]
final class AutoSettleSharedAccountsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_it_settles_an_automatic_account_once_without_a_trigger_user(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        [$a, $b, $c, $shared] = $this->automaticTrio();
        $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);

        self::assertSame(0, Artisan::call('shared:auto-settle'));
        self::assertSame(0, Artisan::call('shared:auto-settle'));

        $settlement = Settlement::query()->sole();
        self::assertSame($shared->id, $settlement->shared_account_id);
        self::assertNull($settlement->triggered_by);
        $payments = $settlement->payments()->get();
        self::assertSame([$b->id, $c->id], $payments->pluck('from_user_id')->all());
        self::assertSame([$a->id, $a->id], $payments->pluck('to_user_id')->all());
        self::assertSame([3_000, 3_000], $payments->pluck('amount_cents')->all());
    }

    public function test_it_notifies_every_member_with_the_account_name(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        Notification::fake();
        [$a, $b, $c, $shared] = $this->automaticTrio();
        $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);

        Artisan::call('shared:auto-settle');

        foreach ([$a, $b, $c] as $member) {
            Notification::assertSentTo(
                $member,
                SettlementCalculated::class,
                static fn(SettlementCalculated $n): bool => $n->type() === 'settlement_calculated'
                    && $n->toArray($member) === ['shared_account_id' => $shared->id, 'name' => $shared->name],
            );
        }
        Notification::assertCount(3);
    }

    public function test_it_stores_the_notification_for_the_ui(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        [$a, $b, , $shared] = $this->automaticTrio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);

        Artisan::call('shared:auto-settle');

        $stored = $b->notifications()->sole();
        self::assertSame(
            ['type' => 'settlement_calculated', 'params' => ['shared_account_id' => $shared->id, 'name' => $shared->name]],
            $stored->data,
        );
    }

    public function test_it_skips_manual_accounts(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        Notification::fake();
        [$a, $b, , $shared] = $this->automaticTrio();
        $shared->settlement_mode = SettlementMode::Manual;
        $shared->save();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);

        Artisan::call('shared:auto-settle');

        self::assertSame(0, Settlement::query()->count());
        Notification::assertNothingSent();
    }

    public function test_it_closes_a_book_with_zero_nets_without_payments_or_notification(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        Notification::fake();
        [$a, $b, , $shared] = $this->automaticTrio();
        $first = $this->book($shared, $a, 2_000, [$a->id => 1_000, $b->id => 1_000]);
        $second = $this->book($shared, $b, 2_000, [$a->id => 1_000, $b->id => 1_000]);

        self::assertSame(0, Artisan::call('shared:auto-settle'));

        $settlement = Settlement::query()->sole();
        self::assertSame(0, SettlementPayment::query()->count());
        self::assertSame($settlement->id, $first->refresh()->settlement_id);
        self::assertSame($settlement->id, $second->refresh()->settlement_id);
        Notification::assertNothingSent();
    }

    public function test_it_closes_an_empty_book(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        $this->automaticTrio();

        Artisan::call('shared:auto-settle');

        self::assertSame(1, Settlement::query()->count());
        self::assertSame(3, Settlement::query()->sole()->members()->count());
    }

    public function test_bookings_created_from_the_berlin_month_boundary_on_stay_in_the_next_book(): void
    {
        Date::setTestNow('2026-10-31 23:30:00');
        [$a, $b, , $shared] = $this->automaticTrio();
        $before = $this->book($shared, $a, 1_000, [$b->id => 1_000], '2026-10-31 22:59:59');
        $recurring = $this->book($shared, $a, 400, [$b->id => 400], '2026-10-31 23:05:00');

        Artisan::call('shared:auto-settle');

        $settlement = Settlement::query()->sole();
        self::assertSame($settlement->id, $before->refresh()->settlement_id);
        self::assertNull($recurring->refresh()->settlement_id);
        self::assertSame([1_000], $settlement->payments()->pluck('amount_cents')->all());
    }

    public function test_an_entry_without_payer_stays_open_when_the_book_closes(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        [$a, $b, , $shared] = $this->automaticTrio();
        $paid = $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        $unpaid = $this->book($shared, $a, 600, [$a->id => 300, $b->id => 300]);
        $unpaid->paid_by = null;
        $unpaid->save();

        Artisan::call('shared:auto-settle');

        $settlement = Settlement::query()->sole();
        self::assertSame($settlement->id, $paid->refresh()->settlement_id);
        self::assertNull($unpaid->refresh()->settlement_id);
        self::assertSame([1_000], $settlement->payments()->pluck('amount_cents')->all());
    }

    public function test_it_skips_accounts_with_open_payments(): void
    {
        Date::setTestNow('2026-10-01 00:30:00');
        [$a, $b, , $shared] = $this->automaticTrio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        Artisan::call('shared:auto-settle');
        self::assertSame(1, SettlementPayment::query()->count());

        Date::setTestNow('2026-11-01 00:30:00');
        Notification::fake();
        $this->book($shared, $a, 500, [$b->id => 500]);
        Artisan::call('shared:auto-settle');

        self::assertSame(1, Settlement::query()->count());
        self::assertSame(1, SettlementPayment::query()->count());
        Notification::assertNothingSent();
    }

    public function test_a_second_run_in_the_same_month_creates_nothing_even_after_the_payments_were_confirmed(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        Notification::fake();
        [$a, $b, , $shared] = $this->automaticTrio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        Artisan::call('shared:auto-settle');
        SettlementPayment::query()->update(['paid_at' => now(), 'confirmed_at' => now()]);
        $this->book($shared, $a, 500, [$b->id => 500]);

        Date::setTestNow('2026-11-30 22:00:00');
        Artisan::call('shared:auto-settle');

        self::assertSame(1, Settlement::query()->count());
        Notification::assertCount(3);
    }

    public function test_the_next_month_settles_again(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        [$a, $b, , $shared] = $this->automaticTrio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        Artisan::call('shared:auto-settle');
        SettlementPayment::query()->update(['paid_at' => now(), 'confirmed_at' => now()]);
        $this->book($shared, $a, 500, [$b->id => 500]);

        Date::setTestNow('2026-12-01 00:30:00');
        Artisan::call('shared:auto-settle');

        self::assertSame(2, Settlement::query()->count());
        self::assertSame([500], SettlementPayment::query()->whereNull('confirmed_at')->pluck('amount_cents')->all());
    }

    public function test_a_manual_settlement_of_the_month_does_not_count_as_the_automatic_one(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        [$a, $b, , $shared] = $this->automaticTrio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        $manual = new Settlement();
        $manual->shared_account_id = $shared->id;
        $manual->triggered_by = $a->id;
        $manual->save();
        $this->book($shared, $a, 500, [$b->id => 500]);

        Artisan::call('shared:auto-settle');

        self::assertSame(2, Settlement::query()->count());
    }

    public function test_the_month_is_judged_in_berlin_time(): void
    {
        Date::setTestNow('2026-10-31 23:30:00');
        [$a, $b, , $shared] = $this->automaticTrio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        Artisan::call('shared:auto-settle');
        SettlementPayment::query()->update(['paid_at' => now(), 'confirmed_at' => now()]);
        $this->book($shared, $a, 500, [$b->id => 500]);

        Date::setTestNow('2026-11-30 22:00:00');
        Artisan::call('shared:auto-settle');
        self::assertSame(1, Settlement::query()->count());

        Date::setTestNow('2026-11-30 23:30:00');
        Artisan::call('shared:auto-settle');
        self::assertSame(2, Settlement::query()->count());
    }

    public function test_an_inconsistent_account_is_logged_and_does_not_block_the_others(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        $this->mock(LoggerInterface::class, static function (MockInterface $logger): void {
            $logger->shouldIgnoreMissing();
            $logger->shouldReceive('warning')->once();
        });
        [$a, $b, , $broken] = $this->automaticTrio();
        $this->book($broken, $a, 1_000, [$b->id => 600]);
        [$d, $e, , $healthy] = $this->automaticTrio();
        $this->book($healthy, $d, 1_000, [$e->id => 1_000]);

        self::assertSame(0, Artisan::call('shared:auto-settle'));

        self::assertSame([$healthy->id], Settlement::query()->pluck('shared_account_id')->all());
    }

    public function test_it_reports_how_many_accounts_were_settled(): void
    {
        Date::setTestNow('2026-11-01 00:30:00');
        [$a, $b, , $shared] = $this->automaticTrio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);

        Artisan::call('shared:auto-settle');

        self::assertSame("Settled 1 shared account(s).\n", Artisan::output());
    }

    public function test_it_is_scheduled_monthly_on_day_one_at_half_past_midnight_berlin_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(static fn(ScheduledEvent $e): bool => str_contains((string) $e->command, 'shared:auto-settle'));

        self::assertInstanceOf(ScheduledEvent::class, $event);
        self::assertSame('30 0 1 * *', $event->expression);
        self::assertSame('Europe/Berlin', $event->timezone);
        self::assertTrue($event->withoutOverlapping);
    }

    /**
     * @param array<int, int> $shares user id => share cents
     * @param string $createdAt UTC; early by default so the booking is part of the book an automatic run closes
     */
    private function book(SharedAccount $shared, User $payer, int $amount, array $shares, string $createdAt = '2026-01-01 12:00:00'): SharedTransaction
    {
        $transaction = SharedTransaction::factory()->createOne([
            'shared_account_id' => $shared->id,
            'created_by' => $payer->id,
            'paid_by' => $payer->id,
            'type' => TransactionType::Expense,
            'amount_cents' => $amount,
            'created_at' => $createdAt,
        ]);

        foreach ($shares as $userId => $cents) {
            $share = new SharedTransactionShare(['user_id' => $userId, 'share_cents' => $cents]);
            $share->shared_transaction_id = $transaction->id;
            $share->save();
        }

        return $transaction;
    }

    /**
     * @return array{User, User, User, SharedAccount}
     */
    private function automaticTrio(): array
    {
        $a = User::factory()->createOne();
        $b = User::factory()->createOne();
        $c = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne(['settlement_mode' => SettlementMode::Automatic]);

        foreach ([$a, $b, $c] as $member) {
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$a, $b, $c, $shared];
    }
}
