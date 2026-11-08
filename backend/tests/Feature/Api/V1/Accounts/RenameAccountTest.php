<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Accounts;

use App\Actions\Accounts\RenameAccountAction;
use App\Domain\Identity\Locale;
use App\Http\Controllers\Api\V1\Accounts\RenameAccountController;
use App\Http\Requests\Api\V1\Accounts\RenameAccountRequest;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\Account;
use App\Models\User;
use App\Policies\AccountPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(RenameAccountController::class)]
#[CoversClass(RenameAccountAction::class)]
#[CoversClass(RenameAccountRequest::class)]
#[CoversClass(AccountResource::class)]
#[CoversClass(AccountPolicy::class)]
final class RenameAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $account = Account::factory()->createOne(['name' => 'Alt']);

        $this->patchJson("/api/v1/accounts/{$account->id}", ['name' => 'Neu'])->assertUnauthorized();

        self::assertSame('Alt', $account->refresh()->name);
    }

    public function test_owner_renames_the_account(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne(['name' => 'Alt', 'opening_balance_cents' => 700]);

        $this->actingAs($user)
            ->patchJson("/api/v1/accounts/{$account->id}", ['name' => 'Neu'])
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $account->id,
                'name' => 'Neu',
                'type' => 'private',
                'is_main' => false,
                'opening_balance_cents' => 700,
                'balance_cents' => 700,
                'archived_at' => null,
                'card_digits' => [],
            ]]);

        self::assertSame('Neu', $account->refresh()->name);
    }

    public function test_main_and_archived_accounts_can_be_renamed(): void
    {
        $user = User::factory()->createOne();
        $main = Account::factory()->for($user)->main()->createOne();
        $archived = Account::factory()->for($user)->archived()->createOne();

        $this->actingAs($user)->patchJson("/api/v1/accounts/{$main->id}", ['name' => 'Haupt'])->assertOk();
        $this->actingAs($user)->patchJson("/api/v1/accounts/{$archived->id}", ['name' => 'Archiv'])->assertOk();

        self::assertSame('Haupt', $main->refresh()->name);
        self::assertSame('Archiv', $archived->refresh()->name);
    }

    public function test_opening_balance_cannot_be_changed(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne(['opening_balance_cents' => 1_000]);

        $this->actingAs($user)
            ->patchJson("/api/v1/accounts/{$account->id}", [
                'name' => 'Neu',
                'opening_balance_cents' => 9_999,
                'is_main' => true,
                'user_id' => User::factory()->createOne()->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.opening_balance_cents', 1_000)
            ->assertJsonPath('data.is_main', false);

        $account->refresh();
        self::assertSame(1_000, $account->opening_balance_cents);
        self::assertFalse($account->is_main);
        self::assertSame($user->id, $account->user_id);
    }

    public function test_foreign_accounts_are_forbidden(): void
    {
        $account = Account::factory()->createOne(['name' => 'Fremd']);

        $this->actingAs(User::factory()->createOne())
            ->patchJson("/api/v1/accounts/{$account->id}", ['name' => 'Meins'])
            ->assertForbidden();

        self::assertSame('Fremd', $account->refresh()->name);
    }

    public function test_authorization_is_checked_before_validation(): void
    {
        $account = Account::factory()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->patchJson("/api/v1/accounts/{$account->id}", ['name' => ''])
            ->assertForbidden();
    }

    public function test_unknown_accounts_are_not_found_without_leaking_model_details(): void
    {
        config(['app.debug' => false]);

        $this->actingAs(User::factory()->createOne(['locale' => Locale::En]))
            ->patchJson('/api/v1/accounts/999999', ['name' => 'Neu'])
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not found.']);
    }

    public function test_non_numeric_account_ids_are_not_found(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->patchJson('/api/v1/accounts/abc', ['name' => 'Neu'])
            ->assertNotFound();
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
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_names_are_rejected(mixed $name): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne(['name' => 'Alt']);

        $this->actingAs($user)
            ->patchJson("/api/v1/accounts/{$account->id}", ['name' => $name])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        self::assertSame('Alt', $account->refresh()->name);
    }

    public function test_a_name_of_50_characters_is_accepted(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->patchJson("/api/v1/accounts/{$account->id}", ['name' => str_repeat('b', 50)])
            ->assertOk();
    }

    public function test_the_name_may_equal_the_name_of_another_account(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->createOne(['name' => 'Bargeld']);
        $account = Account::factory()->for($user)->createOne(['name' => 'Konto']);

        $this->actingAs($user)
            ->patchJson("/api/v1/accounts/{$account->id}", ['name' => 'Bargeld'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Bargeld');
    }
}
