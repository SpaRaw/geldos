<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Ledger;

use App\Actions\Ledger\TransferBetweenAccountsAction;
use App\Domain\Identity\Locale;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Http\Controllers\Api\V1\Ledger\CreateTransferController;
use App\Http\Requests\Api\V1\Ledger\CreateTransferRequest;
use App\Http\Requests\Api\V1\Ledger\UpdateTransactionRequest;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(CreateTransferController::class)]
#[CoversClass(CreateTransferRequest::class)]
#[CoversClass(UpdateTransactionRequest::class)]
#[CoversClass(TransferBetweenAccountsAction::class)]
final class TransferApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->postJson('/api/v1/transfers')->assertUnauthorized();
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_owner_transfers_between_own_accounts(): void
    {
        $user = User::factory()->createOne();
        [$from, $to] = $this->accounts($user, 10_000, 500);

        $response = $this->actingAs($user)->postJson('/api/v1/transfers', $this->payload($from, $to))->assertCreated();

        $transfer = Transaction::query()->sole();
        $response->assertExactJson(['data' => [
            'id' => $transfer->id,
            'account_id' => $from->id,
            'counter_account_id' => $to->id,
            'shared_account_id' => null,
            'type' => 'transfer',
            'amount_cents' => 2_500,
            'booked_on' => '2026-03-05',
            'description' => 'Sparen',
            'payment_method' => null,
            'card_digits' => null,
            'category' => null,
            'shared_pot_movement_id' => null,
            'is_refund' => false,
            'can_edit' => true,
            'closed' => false,
            'created_at' => $transfer->created_at->toJSON(),
        ]]);
        self::assertSame($user->id, $transfer->user_id);
        self::assertNull($transfer->category_id);
        self::assertSame(7_500, $from->refresh()->balance()->cents());
        self::assertSame(3_000, $to->refresh()->balance()->cents());
    }

    public function test_description_is_optional(): void
    {
        $user = User::factory()->createOne();
        [$from, $to] = $this->accounts($user);

        $this->actingAs($user)
            ->postJson('/api/v1/transfers', $this->payload($from, $to, ['description' => null]))
            ->assertCreated()
            ->assertJsonPath('data.description', null);
    }

    public function test_balances_in_account_list_include_transfers(): void
    {
        $user = User::factory()->createOne();
        [$from, $to] = $this->accounts($user, 1_000, 0);
        $this->actingAs($user)->postJson('/api/v1/transfers', $this->payload($from, $to, ['amount_cents' => 400]))->assertCreated();

        $balances = $this->getJson('/api/v1/accounts')->assertOk()->json('data.*.balance_cents');

        self::assertEqualsCanonicalizing([600, 400], $balances);
    }

    public function test_foreign_account_is_forbidden(): void
    {
        $user = User::factory()->createOne();
        [$own] = $this->accounts($user);
        $foreign = Account::factory()->createOne();

        $this->actingAs($user)->postJson('/api/v1/transfers', $this->payload($own, $foreign))->assertForbidden();
        $this->actingAs($user)->postJson('/api/v1/transfers', $this->payload($foreign, $own))->assertForbidden();

        self::assertSame(0, Transaction::query()->count());
    }

    public function test_unknown_account_is_forbidden(): void
    {
        $user = User::factory()->createOne();
        [$own] = $this->accounts($user);

        $this->actingAs($user)
            ->postJson('/api/v1/transfers', $this->payload($own, $own, ['to_account_id' => 999_999]))
            ->assertForbidden();
    }

    public function test_same_account_is_rejected(): void
    {
        $user = User::factory()->createOne();
        [$from] = $this->accounts($user);

        $this->actingAs($user)
            ->postJson('/api/v1/transfers', $this->payload($from, $from))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to_account_id');
    }

    public function test_archived_source_is_rejected(): void
    {
        $user = User::factory()->createOne(['locale' => Locale::En]);
        $from = Account::factory()->for($user)->archived()->createOne();
        $to = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/transfers', $this->payload($from, $to))
            ->assertUnprocessable()
            ->assertJsonPath('errors.account.0', 'Transactions cannot be booked on an archived account.');

        self::assertSame(0, Transaction::query()->count());
    }

    public function test_archived_target_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $from = Account::factory()->for($user)->createOne();
        $to = Account::factory()->for($user)->archived()->createOne();

        $this->actingAs($user)->postJson('/api/v1/transfers', $this->payload($from, $to))->assertUnprocessable();

        self::assertSame(0, Transaction::query()->count());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): iterable
    {
        yield 'amount zero' => [['amount_cents' => 0], 'amount_cents'];

        yield 'amount negative' => [['amount_cents' => -5], 'amount_cents'];

        yield 'amount decimal' => [['amount_cents' => 12.5], 'amount_cents'];

        yield 'amount over limit' => [['amount_cents' => 100_000_000_001], 'amount_cents'];

        yield 'amount missing' => [['amount_cents' => null], 'amount_cents'];

        yield 'date bad format' => [['booked_on' => '05.03.2026'], 'booked_on'];

        yield 'date missing' => [['booked_on' => null], 'booked_on'];

        yield 'description too long' => [['description' => str_repeat('a', 256)], 'description'];

        yield 'from missing' => [['from_account_id' => null], 'from_account_id'];

        yield 'to missing' => [['to_account_id' => null], 'to_account_id'];

        yield 'to not integer' => [['to_account_id' => 'abc'], 'to_account_id'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(array $overrides, string $field): void
    {
        $user = User::factory()->createOne();
        [$from, $to] = $this->accounts($user);

        $this->actingAs($user)
            ->postJson('/api/v1/transfers', $this->payload($from, $to, $overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        self::assertSame(0, Transaction::query()->count());
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_creator_edits_amount_and_balances_follow(): void
    {
        $user = User::factory()->createOne();
        [$from, $to] = $this->accounts($user, 10_000, 0);
        $transfer = $this->book($user, $from, $to);

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transfer->id}", ['amount_cents' => 1_000, 'description' => 'Neu'])
            ->assertOk()
            ->assertJsonPath('data.type', 'transfer')
            ->assertJsonPath('data.amount_cents', 1_000)
            ->assertJsonPath('data.counter_account_id', $to->id)
            ->assertJsonPath('data.category', null);

        self::assertSame(9_000, $from->refresh()->balance()->cents());
        self::assertSame(1_000, $to->refresh()->balance()->cents());
    }

    public function test_transfer_cannot_become_income_or_get_a_category(): void
    {
        $user = User::factory()->createOne();
        [$from, $to] = $this->accounts($user);
        $transfer = $this->book($user, $from, $to);

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transfer->id}", ['type' => 'income'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transfer->id}", ['category_id' => Category::factory()->createOne()->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');

        $transfer->refresh();
        self::assertSame('transfer', $transfer->type->value);
        self::assertNull($transfer->category_id);
    }

    public function test_transfer_type_and_category_cannot_be_nulled(): void
    {
        $user = User::factory()->createOne();
        [$from, $to] = $this->accounts($user);
        $transfer = $this->book($user, $from, $to);

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transfer->id}", ['type' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transfer->id}", ['category_id' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');

        self::assertSame('transfer', $transfer->refresh()->type->value);
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_creator_deletes_and_balances_return(): void
    {
        $user = User::factory()->createOne();
        [$from, $to] = $this->accounts($user, 10_000, 0);
        $transfer = $this->book($user, $from, $to);

        $this->actingAs($user)->deleteJson("/api/v1/transactions/{$transfer->id}")->assertNoContent();

        self::assertSame(10_000, $from->refresh()->balance()->cents());
        self::assertSame(0, $to->refresh()->balance()->cents());
    }

    public function test_other_user_cannot_edit_or_delete(): void
    {
        $user = User::factory()->createOne();
        [$from, $to] = $this->accounts($user);
        $transfer = $this->book($user, $from, $to);
        $other = User::factory()->createOne();

        $this->actingAs($other)->patchJson("/api/v1/transactions/{$transfer->id}", ['amount_cents' => 1])->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/v1/transactions/{$transfer->id}")->assertForbidden();

        self::assertSame(1, Transaction::query()->count());
    }

    /**
     * @return array{Account, Account}
     */
    private function accounts(User $user, int $fromOpening = 0, int $toOpening = 0): array
    {
        return [
            Account::factory()->for($user)->createOne(['opening_balance_cents' => $fromOpening]),
            Account::factory()->for($user)->createOne(['opening_balance_cents' => $toOpening]),
        ];
    }

    private function book(User $user, Account $from, Account $to): Transaction
    {
        $this->actingAs($user)->postJson('/api/v1/transfers', $this->payload($from, $to))->assertCreated();

        return Transaction::query()->sole();
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(Account $from, Account $to, array $overrides = []): array
    {
        return [
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount_cents' => 2_500,
            'booked_on' => '2026-03-05',
            'description' => 'Sparen',
            ...$overrides,
        ];
    }
}
