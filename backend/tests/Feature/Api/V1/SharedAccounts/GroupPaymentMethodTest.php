<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\Dashboard\OwnShareLedger;
use App\Actions\SharedAccounts\ComputePotBalanceAction;
use App\Actions\SharedAccounts\EnsureNoMovementRuleRunning;
use App\Actions\SharedAccounts\LastUsedPayment;
use App\Actions\SharedAccounts\LinkedGroupExpense;
use App\Actions\SharedAccounts\ListPaymentOptionsAction;
use App\Actions\SharedAccounts\LockSharedAccount;
use App\Actions\SharedAccounts\ResolvePaymentCard;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Http\Resources\Api\V1\SharedAccounts\PaymentMethodOptionsResource;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\Settlement;
use App\Models\SharedAccount;
use App\Models\SharedAccountCard;
use App\Models\SharedTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Policies\SharedTransactionPolicy;
use ArrayObject;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * TRA-07, GEM-25, GEM-32: the shared account pays a booking itself (transfer or group card), and a card of another group.
 */
#[CoversClass(ResolvePaymentCard::class)]
#[CoversClass(ListPaymentOptionsAction::class)]
#[CoversClass(LastUsedPayment::class)]
#[CoversClass(PaymentMethodOptionsResource::class)]
#[CoversClass(LinkedGroupExpense::class)]
#[CoversClass(LockSharedAccount::class)]
#[CoversClass(SharedPaymentMethod::class)]
#[CoversClass(SharedTransactionResource::class)]
#[CoversClass(SharedTransactionPolicy::class)]
#[CoversClass(ComputePotBalanceAction::class)]
#[CoversClass(EnsureNoMovementRuleRunning::class)]
#[CoversClass(OwnShareLedger::class)]
final class GroupPaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_the_options_list_group_cards_the_transfer_and_only_my_foreign_cards(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $mine = $this->groupCard($shared, '1111', $me);
        $annas = $this->groupCard($shared, '2222', $anna);
        $other = $this->join($this->group($me, name: 'Haushalt'), $anna);
        $myForeign = $this->groupCard($other, '5555', $me);
        $this->groupCard($other, '6666', $anna);
        $off = $this->group($me, name: 'Aus', bank: false);
        $this->groupCard($off, '7777', $me);

        $this->actingAs($me)->getJson($this->optionsUrl($shared))->assertOk()
            ->assertJsonPath('data.shared_transfer', true)
            ->assertJsonPath('data.group_cards', [
                ['id' => $mine->id, 'digits' => '1111', 'holder' => ['id' => $me->id, 'name' => $me->username]],
                ['id' => $annas->id, 'digits' => '2222', 'holder' => ['id' => $anna->id, 'name' => $anna->username]],
            ])
            ->assertExactJsonStructure(['data' => ['private_cards', 'group_cards', 'foreign_group_cards', 'shared_transfer', 'last_used']])
            ->assertJsonPath('data.foreign_group_cards', [['id' => $myForeign->id, 'digits' => '5555', 'group' => ['id' => $other->id, 'name' => 'Haushalt']]]);
    }

    public function test_last_used_is_my_latest_group_booking_method(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $mine = $this->groupCard($shared, '1111', $me);
        $this->groupCard($shared, '2222', $anna);
        $other = $this->join($this->group($me, name: 'Haushalt'), $anna);
        $foreign = $this->groupCard($other, '5555', $me);
        $last = fn(): TestResponse => $this->actingAs($me)->getJson($this->optionsUrl($shared));

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer']))->assertCreated();
        $last()->assertJsonPath('data.last_used', ['payment_method' => 'shared_transfer', 'card_id' => null]);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'group_card', 'card_id' => $mine->id]))->assertCreated();
        $last()->assertJsonPath('data.last_used', ['payment_method' => 'group_card', 'card_id' => $mine->id]);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $foreign->id]))->assertCreated();
        $last()->assertJsonPath('data.last_used', ['payment_method' => 'foreign_group_card', 'card_id' => $foreign->id]);
    }

    public function test_last_used_is_cash_when_the_group_card_is_gone(): void
    {
        [$me, , $shared] = $this->pair();
        $card = $this->groupCard($shared, '1111', $me);
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'group_card', 'card_id' => $card->id]))->assertCreated();
        $card->delete();

        $this->actingAs($me)->getJson($this->optionsUrl($shared))
            ->assertJsonPath('data.last_used', ['payment_method' => 'cash', 'card_id' => null]);
    }

    public function test_with_the_bank_account_off_no_bank_option_is_offered(): void
    {
        [$me, , $shared] = $this->pair(bank: false);
        $this->groupCard($shared, '1111', $me);

        $this->actingAs($me)->getJson($this->optionsUrl($shared))->assertOk()
            ->assertJsonPath('data.shared_transfer', false)
            ->assertJsonCount(0, 'data.group_cards');
    }

    public function test_a_shared_transfer_has_no_payer_no_mirror_and_lowers_the_bank_balance(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer']))
            ->assertCreated()
            ->assertJsonPath('data.paid_by', null)
            ->assertJsonPath('data.payment_method', 'shared_transfer')
            ->assertJsonPath('data.card_holder', null)
            ->assertJsonPath('data.can_claim', false);

        self::assertSame(0, Transaction::query()->count());
        self::assertSame(0, SharedTransaction::query()->open()->count());
        self::assertSame(-4_200, $this->balance($shared));
    }

    public function test_a_shared_transfer_income_raises_the_bank_balance(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer', 'type' => 'income']))->assertCreated();

        self::assertSame(4_200, $this->balance($shared));
    }

    public function test_a_group_card_stores_digits_and_holder(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->groupCard($shared, '9876', $anna);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'group_card', 'card_id' => $card->id]))
            ->assertCreated()
            ->assertJsonPath('data.paid_by', null)
            ->assertJsonPath('data.card_digits', '9876')
            ->assertJsonPath('data.card_holder', ['id' => $anna->id, 'name' => $anna->username]);

        self::assertSame(0, Transaction::query()->count());
        self::assertSame(-4_200, $this->balance($shared));
    }

    public function test_a_group_card_of_another_group_is_refused_as_group_card(): void
    {
        [$me, , $shared] = $this->pair();
        $foreign = $this->groupCard($this->group($me), '5555', $me);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'group_card', 'card_id' => $foreign->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'group_card', 'card_id' => 999_999]))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
    }

    public function test_a_card_id_is_needed_for_a_group_card_and_refused_for_the_transfer(): void
    {
        [$me, , $shared] = $this->pair();
        $card = $this->groupCard($shared, '9876', $me);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'group_card']))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer', 'card_id' => $card->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
    }

    public function test_the_bank_methods_need_the_bank_account_on(): void
    {
        [$me, , $shared] = $this->pair(bank: false);
        $card = $this->groupCard($shared, '9876', $me);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer']))
            ->assertUnprocessable()->assertJsonValidationErrors(['has_bank_account']);
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'group_card', 'card_id' => $card->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['has_bank_account']);
        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_the_bank_methods_with_a_null_payer_are_no_open_entry(): void
    {
        [$me, , $shared] = $this->pair();
        $card = $this->groupCard($shared, '9876', $me);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer', 'paid_by' => null]))
            ->assertCreated()->assertJsonPath('data.payment_method', 'shared_transfer')->assertJsonPath('data.paid_by', null);
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'group_card', 'card_id' => $card->id, 'paid_by' => null]))
            ->assertCreated()->assertJsonPath('data.payment_method', 'group_card')->assertJsonPath('data.paid_by', null);
        self::assertSame(0, SharedTransaction::query()->open()->count());

        $off = $this->pair(bank: false);
        $this->actingAs($off[0])->postJson($this->url($off[2]), $this->body($off[0], $off[2], ['payment_method' => 'shared_transfer', 'paid_by' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors(['has_bank_account']);
    }

    public function test_a_shared_paid_booking_cannot_combine_with_a_scanned_mirror_account(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, [
            'payment_method' => 'shared_transfer',
            'mirror_account_id' => Account::factory()->for($me)->createOne()->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['mirror_account_id']);
    }

    public function test_an_edit_can_switch_between_cash_and_the_shared_account(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared))->assertCreated());
        self::assertSame(1, Transaction::query()->count());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'shared_transfer'])
            ->assertOk()->assertJsonPath('data.paid_by', null)->assertJsonPath('data.payment_method', 'shared_transfer');
        self::assertSame(0, Transaction::query()->count());
        self::assertSame(-4_200, $this->balance($shared));

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'cash'])
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_by']);
        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'cash', 'paid_by' => $anna->id])
            ->assertOk()->assertJsonPath('data.paid_by', $anna->id);
        self::assertSame(1, Transaction::query()->count());
        self::assertSame(0, $this->balance($shared));
    }

    public function test_an_edit_can_move_to_a_group_card_and_back_clears_the_holder(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->groupCard($shared, '9876', $anna);
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared))->assertCreated());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'group_card', 'card_id' => $card->id])
            ->assertOk()->assertJsonPath('data.card_holder.id', $anna->id)->assertJsonPath('data.card_digits', '9876');
        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'shared_transfer'])
            ->assertOk()->assertJsonPath('data.card_holder', null)->assertJsonPath('data.card_digits', null);
    }

    public function test_bookings_of_the_shared_account_change_only_while_the_bank_account_is_on(): void
    {
        [$me, , $shared] = $this->pair();
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer']))->assertCreated());
        $shared->forceFill(['has_bank_account' => false])->save();

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['description' => 'Neu'])
            ->assertUnprocessable()->assertJsonValidationErrors(['has_bank_account']);
        $this->actingAs($me)->deleteJson("{$this->url($shared)}/{$id}")
            ->assertUnprocessable()->assertJsonValidationErrors(['has_bank_account']);
        self::assertNotNull(SharedTransaction::query()->find($id));
    }

    public function test_the_creator_edits_and_deletes_a_shared_paid_booking(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer']))->assertCreated());

        $this->actingAs($anna)->deleteJson("{$this->url($shared)}/{$id}")->assertForbidden();
        $this->actingAs($me)->deleteJson("{$this->url($shared)}/{$id}")->assertNoContent();
        self::assertSame(0, $this->balance($shared));
    }

    public function test_shared_paid_bookings_change_no_net_and_block_no_settlement(): void
    {
        [$me, , $shared] = $this->pair();
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer']))->assertCreated();

        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")->assertOk()
            ->assertJsonPath('data.debts', [])
            ->assertJsonPath('data.open_entry_count', 0)
            ->assertJsonPath('data.members.0.net_cents', 0);
        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        self::assertNotNull(SharedTransaction::query()->sole()->settlement_id);
        self::assertSame(-4_200, $this->balance($shared));
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_the_own_share_counts_in_category_stats_but_not_in_free_money(): void
    {
        [$me, , $shared] = $this->pair();
        $category = Category::factory()->createOne();
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'shared_transfer', 'category_id' => $category->id]))->assertCreated();
        $month = CarbonImmutable::parse('2026-05-15');
        $ledger = $this->app->make(OwnShareLedger::class);

        self::assertSame(0, $ledger->expense($me, $month)->cents());
        $byCategory = $ledger->expenseByCategory($me, $month->startOfMonth(), $month->endOfMonth());
        self::assertCount(1, $byCategory);
        self::assertSame(2_100, $byCategory[0]->total->cents());
    }

    public function test_a_rule_paid_by_the_shared_account_generates_and_blocks_the_switch_off(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, , $shared] = $this->pair();
        $card = $this->groupCard($shared, '9876', $me);

        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'group_card', 'card_id' => $card->id]))
            ->assertCreated()->assertJsonPath('data.paid_by', null)->assertJsonPath('data.payment_method', 'group_card');

        Artisan::call('ledger:generate-recurring');

        $booked = SharedTransaction::query()->sole();
        self::assertNull($booked->paid_by);
        self::assertSame('9876', $booked->card_digits);
        self::assertSame($me->id, $booked->card_holder_id);
        self::assertSame(0, Transaction::query()->count());
        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => false])
            ->assertUnprocessable()->assertJsonValidationErrors(['has_bank_account']);
    }

    public function test_a_shared_transfer_rule_needs_the_bank_account_on(): void
    {
        [$me, , $shared] = $this->pair(bank: false);

        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'shared_transfer']))
            ->assertUnprocessable()->assertJsonValidationErrors(['has_bank_account']);
    }

    public function test_a_rule_whose_group_card_is_gone_skips_the_occurrence(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, , $shared] = $this->pair();
        $card = $this->groupCard($shared, '9876', $me);
        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'group_card', 'card_id' => $card->id]))->assertCreated();
        $card->delete();

        Artisan::call('ledger:generate-recurring');

        self::assertSame(0, SharedTransaction::query()->count());
        self::assertNull(RecurringTransaction::query()->sole()->group_card_id);
    }

    public function test_a_foreign_card_books_the_holder_as_payer_without_mirror_and_an_expense_in_the_card_group(): void
    {
        [$me, , $shared] = $this->pair();
        $groupA = $this->group($me, name: 'Haushalt');
        $card = $this->groupCard($groupA, '5555', $me);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))
            ->assertCreated()
            ->assertJsonPath('data.paid_by', $me->id)
            ->assertJsonPath('data.payment_method', 'foreign_group_card')
            ->assertJsonPath('data.card_digits', '5555')
            ->assertJsonPath('data.card_group', 'Haushalt');

        self::assertSame(0, Transaction::query()->count());
        $linked = SharedTransaction::query()->where('shared_account_id', $groupA->id)->sole();
        self::assertSame(SharedPaymentMethod::GroupCard, $linked->payment_method);
        self::assertSame(4_200, $linked->amount_cents);
        self::assertSame('REWE', $linked->description);
        self::assertSame('2026-05-04', $linked->booked_on->toDateString());
        self::assertSame('5555', $linked->card_digits);
        self::assertSame($me->id, $linked->card_holder_id);
        self::assertNull($linked->paid_by);
        self::assertSame(4_200, $linked->shares()->sum('share_cents'));
        self::assertSame(-4_200, $this->balance($groupA));
        self::assertSame(0, $this->balance($shared));
    }

    public function test_create_edit_and_delete_lock_both_groups_in_id_order(): void
    {
        [$me, $anna, $lower] = $this->pair();
        $higher = $this->join($this->group($me), $anna);
        $card = $this->groupCard($lower, '5555', $me);
        $locks = $this->recordLocks();

        $id = $this->idOf($this->actingAs($me)->postJson($this->url($higher), $this->body($me, $higher, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))->assertCreated());
        self::assertSame([$lower->id, $higher->id], $locks[0] ?? []);

        $locks->exchangeArray([]);
        $this->actingAs($me)->patchJson($this->url($higher) . '/' . $id, ['description' => 'Edeka'])->assertOk();
        self::assertSame([$lower->id, $higher->id], $locks[0] ?? []);

        $locks->exchangeArray([]);
        $this->actingAs($me)->deleteJson($this->url($higher) . '/' . $id)->assertNoContent();
        self::assertSame([$lower->id, $higher->id], $locks[0] ?? []);
    }

    public function test_an_explicit_other_payer_is_refused_with_a_foreign_card(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->groupCard($this->group($me), '5555', $me);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id, 'paid_by' => $anna->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_by']);
    }

    public function test_a_foreign_card_held_by_someone_else_is_refused(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->groupCard($this->join($this->group($me), $anna), '5555', $anna);

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_a_card_of_this_group_or_of_a_group_without_bank_account_is_no_foreign_card(): void
    {
        [$me, , $shared] = $this->pair();
        $own = $this->groupCard($shared, '1111', $me);
        $off = $this->groupCard($this->group($me, bank: false), '2222', $me);

        foreach ([$own, $off] as $card) {
            $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))
                ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
        }
    }

    public function test_the_foreign_card_needs_its_id_and_the_message_is_the_same_everywhere(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $strangers = $this->groupCard($this->group($anna), '5555', $anna);

        $unknown = $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => 999_999]));
        $foreign = $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $strangers->id]));

        self::assertSame($unknown->json('errors.card_id'), $foreign->json('errors.card_id'));
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card']))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
    }

    public function test_an_edit_in_the_booking_group_updates_the_linked_expense(): void
    {
        [$me, , $shared] = $this->pair();
        $groupA = $this->group($me);
        $card = $this->groupCard($groupA, '5555', $me);
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))->assertCreated());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['description' => 'Neu', 'booked_on' => '2026-05-06'])->assertOk();
        $linked = SharedTransaction::query()->where('shared_account_id', $groupA->id)->sole();
        self::assertSame('Neu', $linked->description);
        self::assertSame('2026-05-06', $linked->booked_on->toDateString());

        $other = $shared->members()->where('users.id', '!=', $me->id)->firstOrFail();
        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['amount_cents' => 1_000, 'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $other->id]]]])->assertOk();
        $linked = SharedTransaction::query()->where('shared_account_id', $groupA->id)->sole();
        self::assertSame(1_000, $linked->amount_cents);
        self::assertSame(-1_000, $this->balance($groupA));
    }

    public function test_leaving_the_foreign_card_removes_the_linked_expense(): void
    {
        [$me, , $shared] = $this->pair();
        $groupA = $this->group($me);
        $card = $this->groupCard($groupA, '5555', $me);
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))->assertCreated());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'cash'])->assertOk()->assertJsonPath('data.card_group', null);

        self::assertSame(0, SharedTransaction::query()->where('shared_account_id', $groupA->id)->count());
        self::assertSame(1, Transaction::query()->count());
    }

    public function test_an_edit_can_switch_to_a_foreign_card(): void
    {
        [$me, , $shared] = $this->pair();
        $groupA = $this->group($me);
        $card = $this->groupCard($groupA, '5555', $me);
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared))->assertCreated());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'foreign_group_card', 'card_id' => $card->id])->assertOk();

        self::assertSame(0, Transaction::query()->count());
        self::assertSame(1, SharedTransaction::query()->where('shared_account_id', $groupA->id)->count());
    }

    public function test_deleting_the_booking_deletes_the_linked_expense(): void
    {
        [$me, , $shared] = $this->pair();
        $groupA = $this->group($me);
        $card = $this->groupCard($groupA, '5555', $me);
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))->assertCreated());

        $this->actingAs($me)->deleteJson("{$this->url($shared)}/{$id}")->assertNoContent();

        self::assertSame(0, SharedTransaction::query()->count());
        self::assertSame(0, $this->balance($groupA));
    }

    public function test_the_linked_expense_is_not_editable_in_its_own_group(): void
    {
        [$me, , $shared] = $this->pair();
        $groupA = $this->group($me);
        $card = $this->groupCard($groupA, '5555', $me);
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))->assertCreated();
        $linked = SharedTransaction::query()->where('shared_account_id', $groupA->id)->sole();

        $this->actingAs($me)->patchJson($this->url($groupA) . "/{$linked->id}", ['description' => 'x'])->assertForbidden();
        $this->actingAs($me)->deleteJson($this->url($groupA) . "/{$linked->id}")->assertForbidden();
        $this->actingAs($me)->getJson($this->url($groupA))->assertOk()
            ->assertJsonPath('data.0.can_edit', false)
            ->assertJsonPath('data.0.payment_method', 'group_card')
            ->assertJsonPath('data.0.card_holder.id', $me->id);
    }

    public function test_the_card_group_stays_locked_while_its_bank_account_is_off_or_its_book_is_closed(): void
    {
        [$me, , $shared] = $this->pair();
        $groupA = $this->group($me);
        $card = $this->groupCard($groupA, '5555', $me);
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))->assertCreated());

        SharedTransaction::query()->where('shared_account_id', $groupA->id)->update(['settlement_id' => $this->settlementOf($groupA)]);
        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['description' => 'Neu'])->assertUnprocessable()->assertJsonValidationErrors(['book']);
        $this->actingAs($me)->deleteJson("{$this->url($shared)}/{$id}")->assertUnprocessable()->assertJsonValidationErrors(['book']);

        SharedTransaction::query()->where('shared_account_id', $groupA->id)->update(['settlement_id' => null]);
        $groupA->forceFill(['has_bank_account' => false])->save();
        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['description' => 'Neu'])->assertUnprocessable()->assertJsonValidationErrors(['has_bank_account']);
        $this->actingAs($me)->deleteJson("{$this->url($shared)}/{$id}")->assertUnprocessable()->assertJsonValidationErrors(['has_bank_account']);
    }

    public function test_a_non_member_of_the_card_group_sees_digits_and_name_only(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $groupA = $this->group($me, name: 'Haushalt');
        $card = $this->groupCard($groupA, '5555', $me);
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))->assertCreated();

        $response = $this->actingAs($anna)->getJson($this->url($shared))->assertOk();
        $response->assertJsonPath('data.0.card_group', 'Haushalt');
        $response->assertJsonMissing(['id' => SharedTransaction::query()->where('shared_account_id', $groupA->id)->sole()->id]);
        $this->actingAs($anna)->getJson($this->url($groupA))->assertForbidden();
    }

    public function test_a_foreign_card_rule_generates_both_bookings(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, , $shared] = $this->pair();
        $groupA = $this->group($me);
        $card = $this->groupCard($groupA, '5555', $me);

        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'foreign_group_card', 'card_id' => $card->id]))
            ->assertCreated()->assertJsonPath('data.paid_by', $me->id)->assertJsonPath('data.card_digits', '5555');

        Artisan::call('ledger:generate-recurring');

        self::assertSame(1, SharedTransaction::query()->where('shared_account_id', $shared->id)->count());
        self::assertSame(1, SharedTransaction::query()->where('shared_account_id', $groupA->id)->count());
        self::assertSame(0, Transaction::query()->count());
    }

    /**
     * Collects the ids of each `LockSharedAccount` call (one ordered `id in (...)` query; Laravel inlines integer keys).
     *
     * @return ArrayObject<int, list<int>>
     */
    private function recordLocks(): ArrayObject
    {
        $locks = new ArrayObject();
        DB::listen(static function (QueryExecuted $query) use ($locks): void {
            if (preg_match('/^select [`"]id[`"] from [`"]shared_accounts[`"] where .* in \(([\d, ]+)\) order by [`"]id[`"] asc/', $query->sql, $match) === 1) {
                $locks->append(array_map(intval(...), explode(',', $match[1])));
            }
        });

        return $locks;
    }

    /**
     * @param TestResponse<JsonResponse> $response
     */
    private function idOf(TestResponse $response): int
    {
        $id = $response->json('data.id');
        self::assertIsInt($id);

        return $id;
    }

    private function balance(SharedAccount $shared): int
    {
        return $this->app->make(ComputePotBalanceAction::class)->handle($shared)->cents();
    }

    private function settlementOf(SharedAccount $shared): int
    {
        $settlement = new Settlement();
        $settlement->shared_account_id = $shared->id;
        $settlement->save();

        return $settlement->id;
    }

    private function groupCard(SharedAccount $shared, string $digits, User $holder): SharedAccountCard
    {
        $card = new SharedAccountCard(['digits' => $digits]);
        $card->shared_account_id = $shared->id;
        $card->holder_id = $holder->id;
        $card->save();

        return $card;
    }

    /**
     * Another group of the given members.
     */
    private function group(User $first, string $name = 'Gruppe', bool $bank = true): SharedAccount
    {
        $group = SharedAccount::factory()->createOne(['name' => $name, 'has_bank_account' => $bank]);
        $group->members()->attach($first->id, ['joined_at' => now()]);

        return $group;
    }

    private function join(SharedAccount $group, User $member): SharedAccount
    {
        $group->members()->attach($member->id, ['joined_at' => now()]);

        return $group;
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function body(User $me, SharedAccount $shared, array $extra = []): array
    {
        $other = $shared->members()->where('users.id', '!=', $me->id)->firstOrFail();

        return [
            'type' => TransactionType::Expense->value,
            'amount_cents' => 4_200,
            'booked_on' => '2026-05-04',
            'description' => 'REWE',
            'category_id' => Category::factory()->createOne()->id,
            'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $other->id]]],
            ...$extra,
        ];
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function ruleBody(User $me, SharedAccount $shared, array $extra = []): array
    {
        return [...$this->body($me, $shared), 'interval' => 'monthly', 'start_on' => '2026-03-10', ...$extra];
    }

    private function url(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/transactions";
    }

    private function ruleUrl(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/recurring-transactions";
    }

    private function optionsUrl(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/payment-methods";
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(bool $bank = true): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne(['has_bank_account' => $bank]);

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$me, $anna, $shared];
    }
}
