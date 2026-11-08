<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Accounts;

use App\Actions\Accounts\ReplaceCardDigitsAction;
use App\Http\Controllers\Api\V1\Accounts\ReplaceCardDigitsController;
use App\Http\Requests\Api\V1\Accounts\ReplaceCardDigitsRequest;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Http\Rules\CardDigit;
use App\Models\Account;
use App\Models\AccountCardDigit;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(ReplaceCardDigitsController::class)]
#[CoversClass(ReplaceCardDigitsAction::class)]
#[CoversClass(ReplaceCardDigitsRequest::class)]
#[CoversClass(CardDigit::class)]
#[CoversClass(AccountResource::class)]
#[CoversClass(AccountCardDigit::class)]
final class ReplaceCardDigitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $account = Account::factory()->createOne();

        $this->putJson("/api/v1/accounts/{$account->id}/card-digits", ['card_digits' => ['1234']])->assertUnauthorized();
    }

    public function test_foreign_accounts_are_forbidden(): void
    {
        $account = Account::factory()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->putJson("/api/v1/accounts/{$account->id}/card-digits", ['card_digits' => ['1234']])
            ->assertForbidden();

        self::assertSame(0, AccountCardDigit::query()->count());
    }

    public function test_owner_replaces_the_list_and_gets_it_sorted_with_leading_zeros(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $account->cardDigits()->create(['digits' => '9999']);

        $this->actingAs($user)
            ->putJson("/api/v1/accounts/{$account->id}/card-digits", ['card_digits' => ['1234', '0042']])
            ->assertOk()
            ->assertJsonPath('data.id', $account->id)
            ->assertJsonPath('data.card_digits', ['0042', '1234']);

        self::assertSame(['0042', '1234'], AccountCardDigit::query()->orderBy('digits')->pluck('digits')->all());
    }

    public function test_empty_array_clears_the_list(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $account->cardDigits()->create(['digits' => '1234']);

        $this->actingAs($user)
            ->putJson("/api/v1/accounts/{$account->id}/card-digits", ['card_digits' => []])
            ->assertOk()
            ->assertJsonPath('data.card_digits', []);

        self::assertSame(0, AccountCardDigit::query()->count());
    }

    public function test_same_digits_may_sit_on_two_own_accounts_and_on_accounts_of_two_users(): void
    {
        $user = User::factory()->createOne();
        $first = Account::factory()->for($user)->createOne();
        $second = Account::factory()->for($user)->createOne();
        Account::factory()->createOne()->cardDigits()->create(['digits' => '1234']);

        $this->actingAs($user)->putJson("/api/v1/accounts/{$first->id}/card-digits", ['card_digits' => ['1234']])->assertOk();
        $this->actingAs($user)->putJson("/api/v1/accounts/{$second->id}/card-digits", ['card_digits' => ['1234']])->assertOk();

        self::assertSame(3, AccountCardDigit::query()->where('digits', '1234')->count());
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidLists(): iterable
    {
        yield 'missing' => [null, 'card_digits'];

        yield 'not an array' => ['1234', 'card_digits'];

        yield 'too short' => [['123'], 'card_digits.0'];

        yield 'too long' => [['12345'], 'card_digits.0'];

        yield 'letter' => [['12a4'], 'card_digits.0'];

        yield 'integer' => [[1234], 'card_digits.0'];

        yield 'unicode digits' => [['١٢٣٤'], 'card_digits.0'];

        yield 'duplicate' => [['1234', '1234'], 'card_digits.0'];

        yield 'eleven entries' => [array_map(static fn(int $i): string => sprintf('%04d', $i), range(1, 11)), 'card_digits'];
    }

    #[DataProvider('invalidLists')]
    public function test_invalid_lists_are_rejected_and_nothing_changes(mixed $cardDigits, string $errorKey): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $account->cardDigits()->create(['digits' => '5555']);

        $this->actingAs($user)
            ->putJson("/api/v1/accounts/{$account->id}/card-digits", ['card_digits' => $cardDigits])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey]);

        self::assertSame(['5555'], AccountCardDigit::query()->pluck('digits')->all());
    }

    public function test_ten_entries_are_accepted(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->putJson("/api/v1/accounts/{$account->id}/card-digits", [
                'card_digits' => array_map(static fn(int $i): string => sprintf('%04d', $i), range(1, 10)),
            ])
            ->assertOk()
            ->assertJsonCount(10, 'data.card_digits');
    }

    public function test_list_exposes_sorted_digits_without_a_query_per_account(): void
    {
        $user = User::factory()->createOne();

        foreach (Account::factory()->count(5)->for($user)->create() as $account) {
            $account->cardDigits()->createMany([['digits' => '2222'], ['digits' => '0101']]);
        }

        DB::enableQueryLog();
        $response = $this->actingAs($user)->getJson('/api/v1/accounts')->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertJsonPath('data.0.card_digits', ['0101', '2222']);
        $digitQueries = array_filter($queries, static fn(array $q): bool => str_contains($q['query'], 'account_card_digits'));
        self::assertCount(1, $digitQueries);
    }

    public function test_create_rename_archive_and_unarchive_return_card_digits(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $account->cardDigits()->create(['digits' => '0042']);

        $this->actingAs($user)->postJson('/api/v1/accounts', ['name' => 'Neu', 'opening_balance_cents' => 0])
            ->assertCreated()->assertJsonPath('data.card_digits', []);
        $this->actingAs($user)->patchJson("/api/v1/accounts/{$account->id}", ['name' => 'X'])
            ->assertOk()->assertJsonPath('data.card_digits', ['0042']);
        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/archive")
            ->assertOk()->assertJsonPath('data.card_digits', ['0042']);
        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/unarchive")
            ->assertOk()->assertJsonPath('data.card_digits', ['0042']);
    }

    public function test_digits_never_reach_other_users(): void
    {
        $owner = User::factory()->createOne();
        $member = User::factory()->createOne();
        $account = Account::factory()->for($owner)->createOne();
        $this->actingAs($owner)
            ->putJson("/api/v1/accounts/{$account->id}/card-digits", ['card_digits' => ['7391']])
            ->assertOk();

        $shared = SharedAccount::factory()->createOne();
        $shared->members()->attach([$owner->id, $member->id], ['joined_at' => now()]);
        $shared->members()->updateExistingPivot($owner->id, ['target_account_id' => $account->id]);

        $urls = [
            "/api/v1/shared-accounts/{$shared->id}",
            '/api/v1/shared-accounts',
            "/api/v1/shared-accounts/{$shared->id}/transactions",
            "/api/v1/shared-accounts/{$shared->id}/balances",
            '/api/v1/notifications',
            '/api/v1/accounts',
        ];

        foreach ($urls as $url) {
            $body = (string) $this->actingAs($member)->getJson($url)->getContent();
            self::assertStringNotContainsString('7391', $body, $url);
            self::assertStringNotContainsString('card_digits', $body, $url);
        }
    }
}
