<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\Account;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Account::class)]
final class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_date_is_an_immutable_date(): void
    {
        $account = Account::factory()->archived()->createOne()->refresh();

        self::assertInstanceOf(CarbonImmutable::class, $account->archived_at);
    }

    public function test_factory_creates_a_private_non_main_active_account_by_default(): void
    {
        $account = Account::factory()->createOne();

        self::assertFalse($account->is_main);
        self::assertNull($account->archived_at);
        self::assertSame(0, $account->opening_balance_cents);
    }

    public function test_factory_main_state_marks_the_main_account(): void
    {
        self::assertTrue(Account::factory()->main()->createOne()->is_main);
    }

    public function test_new_accounts_start_complete_without_a_reload(): void
    {
        $account = new Account();

        self::assertFalse($account->is_main);
        self::assertNull($account->archived_at);
        self::assertSame(0, $account->opening_balance_cents);
    }

    public function test_account_belongs_to_its_owner_and_the_owner_lists_it(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        self::assertSame($user->id, $account->user()->sole()->id);
        self::assertTrue($user->accounts()->sole()->is($account));
    }

    public function test_balance_is_derived_from_the_opening_balance(): void
    {
        $account = Account::factory()->createOne(['opening_balance_cents' => -12_345]);

        self::assertSame(-12_345, $account->balance()->cents());
    }
}
