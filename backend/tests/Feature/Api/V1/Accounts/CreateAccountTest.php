<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Accounts;

use App\Actions\Accounts\CreateAccountAction;
use App\Domain\Identity\Locale;
use App\Http\Controllers\Api\V1\Accounts\CreateAccountController;
use App\Http\Requests\Api\V1\Accounts\CreateAccountRequest;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(CreateAccountController::class)]
#[CoversClass(CreateAccountAction::class)]
#[CoversClass(CreateAccountRequest::class)]
#[CoversClass(AccountResource::class)]
final class CreateAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->postJson('/api/v1/accounts', ['name' => 'Bargeld'])->assertUnauthorized();

        self::assertSame(0, Account::query()->count());
    }

    public function test_an_account_is_created_for_the_signed_in_user(): void
    {
        $user = User::factory()->createOne();

        $response = $this->actingAs($user)
            ->postJson('/api/v1/accounts', ['name' => 'Bargeld', 'opening_balance_cents' => 15_000])
            ->assertCreated();

        $account = Account::query()->firstOrFail();
        $response->assertExactJson(['data' => [
            'id' => $account->id,
            'name' => 'Bargeld',
            'type' => 'private',
            'is_main' => false,
            'opening_balance_cents' => 15_000,
            'balance_cents' => 15_000,
            'archived_at' => null,
            'card_digits' => [],
        ]]);
        self::assertSame($user->id, $account->user_id);
    }

    public function test_opening_balance_defaults_to_zero(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/accounts', ['name' => 'Bargeld'])
            ->assertCreated()
            ->assertJsonPath('data.opening_balance_cents', 0)
            ->assertJsonPath('data.balance_cents', 0);
    }

    public function test_opening_balance_may_be_negative(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/accounts', ['name' => 'Kreditkarte', 'opening_balance_cents' => -4_999])
            ->assertCreated()
            ->assertJsonPath('data.opening_balance_cents', -4_999)
            ->assertJsonPath('data.balance_cents', -4_999);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function balancesWithinTheLimit(): iterable
    {
        yield 'upper limit' => [100_000_000_000];

        yield 'lower limit' => [-100_000_000_000];
    }

    #[DataProvider('balancesWithinTheLimit')]
    public function test_opening_balance_may_reach_the_limit(int $cents): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/accounts', ['name' => 'Depot', 'opening_balance_cents' => $cents])
            ->assertCreated()
            ->assertJsonPath('data.opening_balance_cents', $cents);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidOpeningBalances(): iterable
    {
        yield 'above the limit' => [100_000_000_001];

        yield 'below the limit' => [-100_000_000_001];

        yield 'decimal string' => ['12.5'];

        yield 'integer string' => ['12'];

        yield 'float' => [12.5];

        yield 'boolean' => [true];

        yield 'null' => [null];

        yield 'array' => [[1]];

        yield 'beyond the integer range' => [1.0e30];
    }

    #[DataProvider('invalidOpeningBalances')]
    public function test_invalid_opening_balances_are_rejected(mixed $balance): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/accounts', ['name' => 'Bargeld', 'opening_balance_cents' => $balance])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['opening_balance_cents']);

        self::assertSame(0, Account::query()->count());
    }

    public function test_a_float_with_a_zero_fraction_is_rejected(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->call(
                'POST',
                '/api/v1/accounts',
                server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
                content: '{"name":"Bargeld","opening_balance_cents":12.0}',
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['opening_balance_cents']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidNames(): iterable
    {
        yield 'missing' => [null];

        yield 'empty' => [''];

        yield 'blank' => ['   '];

        yield '51 characters' => [str_repeat('a', 51)];

        yield 'number' => [42];

        yield 'array' => [['Bargeld']];
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_names_are_rejected(mixed $name): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/accounts', ['name' => $name, 'opening_balance_cents' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        self::assertSame(0, Account::query()->count());
    }

    public function test_name_without_a_key_is_rejected(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/accounts', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_names_of_1_and_50_characters_are_accepted(): void
    {
        $user = User::factory()->createOne();
        $fifty = str_repeat('ä', 50);

        $this->actingAs($user)->postJson('/api/v1/accounts', ['name' => 'B'])->assertCreated();
        $this->actingAs($user)->postJson('/api/v1/accounts', ['name' => $fifty])->assertCreated();

        self::assertSame(['B', $fifty], Account::query()->orderBy('id')->pluck('name')->all());
    }

    public function test_surrounding_whitespace_is_trimmed(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/accounts', ['name' => '  Bargeld  '])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Bargeld');
    }

    public function test_account_names_may_repeat(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->postJson('/api/v1/accounts', ['name' => 'Bargeld'])->assertCreated();
        $this->actingAs($user)->postJson('/api/v1/accounts', ['name' => 'Bargeld'])->assertCreated();

        self::assertSame(2, Account::query()->count());
    }

    public function test_ownership_and_flags_cannot_be_set_by_the_client(): void
    {
        $user = User::factory()->createOne();
        $other = User::factory()->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/accounts', [
                'name' => 'Bargeld',
                'user_id' => $other->id,
                'is_main' => true,
                'type' => 'investment',
                'archived_at' => '2026-01-01T00:00:00Z',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_main', false)
            ->assertJsonPath('data.type', 'private')
            ->assertJsonPath('data.archived_at', null);

        $account = Account::query()->firstOrFail();
        self::assertSame($user->id, $account->user_id);
        self::assertFalse($account->is_main);
    }

    public function test_validation_messages_are_english_for_an_english_user(): void
    {
        $user = User::factory()->createOne(['locale' => Locale::En]);

        $this->actingAs($user)->postJson('/api/v1/accounts', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'The name field is required.');
    }

    public function test_validation_messages_are_german_for_a_german_user(): void
    {
        $user = User::factory()->createOne(['locale' => Locale::De]);

        $this->actingAs($user)->postJson('/api/v1/accounts', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Das Feld Name ist erforderlich.');
    }
}
