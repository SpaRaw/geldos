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
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_accounts_expose_the_agreed_fields_only(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne(['name' => 'Bargeld', 'opening_balance_cents' => -2_550]);

        $this->actingAs($user)
            ->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0', [
                'id' => $account->id,
                'name' => 'Bargeld',
                'type' => 'private',
                'is_main' => false,
                'opening_balance_cents' => -2_550,
                'balance_cents' => -2_550,
                'archived_at' => null,
                'card_digits' => [],
            ]);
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

    public function test_the_list_is_paginated_inside_the_data_envelope(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id']],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.total', 1);
    }

    public function test_a_page_holds_up_to_100_accounts_by_default(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->count(101)->create();

        $this->actingAs($user)
            ->getJson('/api/v1/accounts')
            ->assertOk()
            ->assertJsonCount(100, 'data')
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonPath('meta.total', 101)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_pages_follow_the_account_order(): void
    {
        $user = User::factory()->createOne();

        foreach (['Anna', 'Berta', 'Clara', 'Dora', 'Emma'] as $name) {
            Account::factory()->for($user)->createOne(['name' => $name]);
        }

        $first = $this->actingAs($user)->getJson('/api/v1/accounts?per_page=2')->assertOk();
        $second = $this->actingAs($user)->getJson('/api/v1/accounts?per_page=2&page=2')->assertOk();
        $last = $this->actingAs($user)->getJson('/api/v1/accounts?per_page=2&page=3')->assertOk();

        $first->assertJsonPath('data.*.name', ['Anna', 'Berta'])
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3);
        $second->assertJsonPath('data.*.name', ['Clara', 'Dora'])->assertJsonPath('meta.current_page', 2);
        $last->assertJsonPath('data.*.name', ['Emma']);
    }

    public function test_page_links_keep_the_filters(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->count(3)->create();

        $nextUrl = $this->actingAs($user)
            ->getJson('/api/v1/accounts?archived=1&per_page=2')
            ->assertOk()
            ->json('links.next');

        self::assertIsString($nextUrl);
        self::assertStringContainsString('page=2', $nextUrl);
        self::assertStringContainsString('archived=1', $nextUrl);
        self::assertStringContainsString('per_page=2', $nextUrl);
    }

    public function test_the_total_counts_only_the_listed_accounts(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->createOne();
        Account::factory()->for($user)->archived()->createOne();
        Account::factory()->for(User::factory()->createOne())->createOne();

        $this->actingAs($user)->getJson('/api/v1/accounts')->assertJsonPath('meta.total', 1);
        $this->actingAs($user)->getJson('/api/v1/accounts?archived=1')->assertJsonPath('meta.total', 2);
    }

    public function test_the_page_size_may_reach_the_bounds(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->createOne();

        $this->actingAs($user)->getJson('/api/v1/accounts?per_page=1')->assertOk()->assertJsonPath('meta.per_page', 1);
        $this->actingAs($user)->getJson('/api/v1/accounts?per_page=100')->assertOk()->assertJsonPath('meta.per_page', 100);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPageSizes(): iterable
    {
        yield 'zero' => ['0'];

        yield 'negative' => ['-1'];

        yield 'above the maximum' => ['101'];

        yield 'text' => ['abc'];

        yield 'decimal' => ['1.5'];

        yield 'empty' => [''];
    }

    #[DataProvider('invalidPageSizes')]
    public function test_invalid_page_sizes_are_rejected(string $perPage): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/accounts?per_page=' . $perPage)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_listing_needs_two_queries_however_many_accounts_exist(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->count(3)->create();
        Account::factory()->for($user)->archived()->count(2)->create();

        $this->actingAs($user);
        DB::enableQueryLog();

        $this->getJson('/api/v1/accounts')->assertOk()->assertJsonCount(3, 'data');
        $activeQueries = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->getJson('/api/v1/accounts?archived=1')->assertOk()->assertJsonCount(5, 'data');
        $allQueries = count(DB::getQueryLog());

        Account::factory()->for($user)->count(10)->create();
        DB::flushQueryLog();
        $this->getJson('/api/v1/accounts?archived=1')->assertOk()->assertJsonCount(15, 'data');

        $manyQueries = count(DB::getQueryLog());

        self::assertSame(3, $activeQueries, 'count, page and card digits query');
        self::assertSame(3, $allQueries);
        self::assertSame(3, $manyQueries);
    }
}
