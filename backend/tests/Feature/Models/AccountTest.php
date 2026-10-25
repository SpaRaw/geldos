<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Models\Account;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @throws MoneyOverflow
     */
    public function test_balance_is_derived_from_the_opening_balance(): void
    {
        $account = Account::factory()->createOne(['opening_balance_cents' => -12_345]);

        self::assertSame(-12_345, $account->balance()->cents());
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function protectedAttributes(): iterable
    {
        yield 'main flag (KON-02)' => ['is_main', true];

        yield 'type' => ['type', 'private'];

        yield 'owner' => ['user_id', 1];

        yield 'archive date' => ['archived_at', '2026-01-01 00:00:00'];
    }

    #[DataProvider('protectedAttributes')]
    public function test_protected_attributes_cannot_be_mass_assigned(string $attribute, mixed $value): void
    {
        $this->expectException(MassAssignmentException::class);

        Account::query()->create(['name' => 'Bargeld', $attribute => $value]);
    }

    public function test_name_and_opening_balance_can_be_mass_assigned(): void
    {
        $account = new Account(['name' => 'Bargeld', 'opening_balance_cents' => 500]);

        self::assertSame('Bargeld', $account->name);
        self::assertSame(500, $account->opening_balance_cents);
    }
}
