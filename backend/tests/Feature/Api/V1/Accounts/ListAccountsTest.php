<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Accounts;

use App\Actions\Accounts\ListAccountsAction;
use App\Http\Controllers\Api\V1\Accounts\ListAccountsController;
use App\Http\Requests\Api\V1\Accounts\ListAccountsRequest;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(ListAccountsController::class)]
#[CoversClass(ListAccountsAction::class)]
#[CoversClass(ListAccountsRequest::class)]
#[CoversClass(AccountResource::class)]
final class ListAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/accounts')->assertUnauthorized();
    }

    public function test_users_without_accounts_get_an_empty_list(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_accounts_expose_the_agreed_fields_only(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne(['name' => 'Bargeld', 'opening_balance_cents' => -2_550]);

        $this->actingAs($user)
            ->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertExactJson(['data' => [[
                'id' => $account->id,
                'name' => 'Bargeld',
                'type' => 'private',
                'is_main' => false,
                'opening_balance_cents' => -2_550,
                'balance_cents' => -2_550,
                'archived_at' => null,
            ]]]);
    }

    public function test_only_own_accounts_are_listed(): void
    {
        $user = User::factory()->createOne();
        $own = Account::factory()->for($user)->createOne();
        Account::factory()->for(User::factory()->createOne())->createOne();

        $response = $this->actingAs($user)->getJson('/api/v1/accounts')->assertOk();

        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
    }

    public function test_main_account_comes_first_then_accounts_by_name(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->createOne(['name' => 'Zeta']);
        Account::factory()->for($user)->createOne(['name' => 'Alpha']);
        Account::factory()->for($user)->main()->createOne(['name' => 'Sparkonto']);
        Account::factory()->for($user)->createOne(['name' => 'Mitte']);

        $this->actingAs($user)
            ->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Sparkonto', 'Alpha', 'Mitte', 'Zeta']);
    }

    public function test_accounts_with_the_same_name_keep_a_stable_order(): void
    {
        $user = User::factory()->createOne();
        $first = Account::factory()->for($user)->createOne(['name' => 'Bargeld']);
        $second = Account::factory()->for($user)->createOne(['name' => 'Bargeld']);

        $this->actingAs($user)
            ->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$first->id, $second->id]);
    }

    public function test_archived_accounts_are_hidden_by_default(): void
    {
        $user = User::factory()->createOne();
        $active = Account::factory()->for($user)->createOne(['name' => 'Aktiv']);
        Account::factory()->for($user)->archived()->createOne(['name' => 'Alt']);

        $this->actingAs($user)
            ->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$active->id]);
    }

    public function test_archived_flag_includes_archived_accounts(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->createOne(['name' => 'Aktiv']);
        $archived = Account::factory()->for($user)->archived()->createOne(['name' => 'Alt']);

        $response = $this->actingAs($user)->getJson('/api/v1/accounts?archived=1')->assertOk();

        $response->assertJsonPath('data.*.name', ['Aktiv', 'Alt'])->assertJsonPath('data.1.id', $archived->id);
        self::assertNotNull($response->json('data.1.archived_at'));
    }

    public function test_archived_flag_off_hides_archived_accounts(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->archived()->createOne();

        $this->actingAs($user)
            ->getJson('/api/v1/accounts?archived=0')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_archived_flag_never_reveals_foreign_accounts(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for(User::factory()->createOne())->archived()->createOne();

        $this->actingAs($user)
            ->getJson('/api/v1/accounts?archived=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_archived_flag_must_be_a_boolean(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/accounts?archived=maybe')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['archived']);
    }

    public function test_balance_is_the_opening_balance_until_transactions_exist(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->createOne(['opening_balance_cents' => 123_456]);

        $this->actingAs($user)
            ->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertJsonPath('data.0.opening_balance_cents', 123_456)
            ->assertJsonPath('data.0.balance_cents', 123_456);
    }
}
