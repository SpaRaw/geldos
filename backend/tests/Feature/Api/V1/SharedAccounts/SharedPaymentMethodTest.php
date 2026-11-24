<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateOpenSharedTransactionAction;
use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Actions\SharedAccounts\CreateSharedTransactionOnAccountAction;
use App\Actions\SharedAccounts\EditSharedTransaction;
use App\Actions\SharedAccounts\LastUsedPayment;
use App\Actions\SharedAccounts\MemberCards;
use App\Actions\SharedAccounts\MirrorSharedTransactionAction;
use App\Actions\SharedAccounts\PersistSharedTransaction;
use App\Actions\SharedAccounts\UpdateSharedTransactionAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionWithSplitAction;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Http\Controllers\Api\V1\SharedAccounts\ListPaymentMethodsController;
use App\Http\Resources\Api\V1\SharedAccounts\PaymentMethodOptionsResource;
use App\Models\Account;
use App\Models\AccountCardDigit;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * TRA-07, VER-05, KON-09: shared bookings carry a payment method; a member's private card fixes payer and mirror account.
 */
#[CoversClass(CreateOpenSharedTransactionAction::class)]
#[CoversClass(CreateSharedTransactionOnAccountAction::class)]
#[CoversClass(PersistSharedTransaction::class)]
#[CoversClass(MemberCards::class)]
#[CoversClass(LastUsedPayment::class)]
#[CoversClass(PaymentMethodOptionsResource::class)]
#[CoversClass(ListPaymentMethodsController::class)]
#[CoversClass(CreateSharedTransactionAction::class)]
#[CoversClass(UpdateSharedTransactionAction::class)]
#[CoversClass(UpdateSharedTransactionWithSplitAction::class)]
#[CoversClass(EditSharedTransaction::class)]
#[CoversClass(MirrorSharedTransactionAction::class)]
#[CoversClass(SharedPaymentMethod::class)]
final class SharedPaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_the_options_list_member_cards_without_account_names_or_ids(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $mine = $this->card($me, '1111');
        $annas = $this->card($anna, '2222');

        $response = $this->actingAs($me)->getJson($this->optionsUrl($shared))->assertOk();

        $response->assertExactJson(['data' => [
            'private_cards' => [
                ['id' => $mine->id, 'digits' => '1111', 'owner' => ['id' => $me->id, 'name' => $me->username]],
                ['id' => $annas->id, 'digits' => '2222', 'owner' => ['id' => $anna->id, 'name' => $anna->username]],
            ],
            'group_cards' => [],
            'foreign_group_cards' => [],
            'shared_transfer' => false,
            'last_used' => ['payment_method' => 'cash', 'card_id' => null],
        ]]);
    }

    public function test_last_used_is_my_latest_booking_card(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->card($anna, '1234');
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))->assertCreated();

        $this->actingAs($me)->getJson($this->optionsUrl($shared))
            ->assertJsonPath('data.last_used', ['payment_method' => 'private_card', 'card_id' => $card->id]);
    }

    public function test_last_used_transfer_has_no_card(): void
    {
        [$me, , $shared] = $this->pair();
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_transfer']))->assertCreated();

        $this->actingAs($me)->getJson($this->optionsUrl($shared))
            ->assertJsonPath('data.last_used', ['payment_method' => 'private_transfer', 'card_id' => null]);
    }

    public function test_last_used_ignores_bookings_of_others(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->actingAs($anna)->postJson($this->url($shared), $this->body($anna, $shared, ['payment_method' => 'private_transfer']))->assertCreated();

        $this->actingAs($me)->getJson($this->optionsUrl($shared))
            ->assertJsonPath('data.last_used', ['payment_method' => 'cash', 'card_id' => null]);
    }

    public function test_last_used_is_cash_when_two_cards_of_the_owner_share_the_ending(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $first = $this->card($anna, '1234');
        $this->card($anna, '1234');
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $first->id]))->assertCreated();

        $this->actingAs($me)->getJson($this->optionsUrl($shared))
            ->assertJsonPath('data.last_used', ['payment_method' => 'cash', 'card_id' => null]);
    }

    public function test_last_used_falls_back_to_cash_when_the_card_is_gone(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->card($anna, '1234');
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))->assertCreated();
        $card->account->forceFill(['archived_at' => now()])->save();

        $this->actingAs($me)->getJson($this->optionsUrl($shared))
            ->assertJsonPath('data.last_used', ['payment_method' => 'cash', 'card_id' => null]);
    }

    public function test_the_options_hide_archived_and_non_member_cards(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $stranger = User::factory()->createOne();
        $this->card($stranger, '3333');
        $this->card($anna, '4444', archived: true);
        $visible = $this->card($me, '5555');

        $this->actingAs($me)->getJson($this->optionsUrl($shared))
            ->assertOk()
            ->assertJsonCount(1, 'data.private_cards')
            ->assertJsonPath('data.private_cards.0.id', $visible->id);
    }

    public function test_a_former_member_card_is_hidden(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->card($anna, '4444');
        $shared->members()->detach($anna->id);

        $this->actingAs($me)->getJson($this->optionsUrl($shared))->assertOk()->assertJsonCount(0, 'data.private_cards');
    }

    public function test_the_options_need_a_login_and_membership(): void
    {
        [, , $shared] = $this->pair();

        $this->getJson($this->optionsUrl($shared))->assertUnauthorized();
        $this->actingAs(User::factory()->createOne())->getJson($this->optionsUrl($shared))->assertForbidden();
    }

    public function test_a_booking_defaults_to_cash(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.card_digits', null);

        $mirror = Transaction::query()->sole();
        self::assertSame('cash', $mirror->payment_method?->value);
        self::assertNull($mirror->card_digits);
    }

    public function test_a_private_card_books_the_owner_as_payer_and_mirrors_to_the_card_account(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->cardOn(Account::factory()->for($anna)->createOne(), '1234');

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))
            ->assertCreated()
            ->assertJsonPath('data.paid_by', $anna->id)
            ->assertJsonPath('data.payment_method', 'private_card')
            ->assertJsonPath('data.card_digits', '1234');

        $mirror = Transaction::query()->sole();
        self::assertSame($card->account_id, $mirror->account_id);
        self::assertSame($anna->id, $mirror->user_id);
        self::assertSame('card', $mirror->payment_method?->value);
        self::assertSame('1234', $mirror->card_digits);
    }

    public function test_the_owner_as_explicit_payer_is_fine(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->card($anna, '1234');

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id, 'paid_by' => $anna->id]))
            ->assertCreated();
    }

    public function test_an_edit_keeps_the_mirror_in_the_card_account(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->cardOn(Account::factory()->for($anna)->createOne(), '1234');
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))
            ->assertCreated());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['description' => 'Neu'])->assertOk()
            ->assertJsonPath('data.payment_method', 'private_card');

        $mirror = Transaction::query()->sole();
        self::assertSame($card->account_id, $mirror->account_id);
        self::assertSame('1234', $mirror->card_digits);
        self::assertSame('Neu', $mirror->description);
    }

    public function test_an_edit_can_switch_to_a_card(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->cardOn(Account::factory()->for($anna)->createOne(), '1234');
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared))->assertCreated());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'private_card', 'card_id' => $card->id])
            ->assertOk()
            ->assertJsonPath('data.paid_by', $anna->id)
            ->assertJsonPath('data.card_digits', '1234');

        $mirror = Transaction::query()->sole();
        self::assertSame($anna->id, $mirror->user_id);
        self::assertSame($card->account_id, $mirror->account_id);
    }

    public function test_an_edit_from_card_to_cash_clears_the_digits(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->card($anna, '1234');
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))
            ->assertCreated());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'cash'])
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.card_digits', null);

        $mirror = Transaction::query()->sole();
        self::assertSame('cash', $mirror->payment_method?->value);
        self::assertNull($mirror->card_digits);
        self::assertSame($card->account_id, $mirror->account_id);
    }

    public function test_the_payer_of_a_card_booking_cannot_change(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->card($anna, '1234');
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))
            ->assertCreated());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['paid_by' => $me->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_by']);
    }

    public function test_a_mismatching_or_open_payer_is_rejected_with_a_card(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->card($anna, '1234');

        foreach ([$me->id, null] as $payer) {
            $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id, 'paid_by' => $payer]))
                ->assertUnprocessable()->assertJsonValidationErrors(['paid_by']);
        }

        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_every_unusable_card_gets_the_same_message(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $stranger = User::factory()->createOne();
        $foreign = $this->card($stranger, '1111');
        $archived = $this->card($anna, '2222', archived: true);
        $messages = [];

        foreach ([$foreign->id, $archived->id, 999_999] as $cardId) {
            $response = $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $cardId]))
                ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
            $messages[] = $response->json('errors.card_id');
        }

        self::assertCount(1, array_unique($messages, SORT_REGULAR));
        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_a_card_of_another_group_member_is_unusable_in_this_group(): void
    {
        [$me, , $shared] = $this->pair();
        $otherGroup = SharedAccount::factory()->createOne();
        $outsider = User::factory()->createOne();
        $otherGroup->members()->attach($outsider->id, ['joined_at' => now()]);
        $card = $this->card($outsider, '9999');

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
    }

    public function test_a_card_needs_its_id_and_an_id_needs_a_card(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->card($anna, '1234');

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_card']))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'cash', 'card_id' => $card->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
    }

    public function test_an_unknown_method_is_rejected(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'bitcoin']))
            ->assertUnprocessable()->assertJsonValidationErrors(['payment_method']);
    }

    public function test_private_transfer_mirrors_as_transfer_with_the_chosen_payer(): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_transfer', 'paid_by' => $anna->id]))
            ->assertCreated()->assertJsonPath('data.payment_method', 'private_transfer');

        $mirror = Transaction::query()->sole();
        self::assertSame($anna->id, $mirror->user_id);
        self::assertSame('transfer', $mirror->payment_method?->value);
    }

    public function test_an_open_payer_only_works_with_cash(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'private_transfer', 'paid_by' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_by']);
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['payment_method' => 'cash', 'paid_by' => null]))
            ->assertCreated();
    }

    public function test_an_open_entry_cannot_switch_to_transfer_without_a_payer(): void
    {
        [$me, , $shared] = $this->pair();
        $id = $this->idOf($this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['paid_by' => null]))->assertCreated());

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$id}", ['payment_method' => 'private_transfer'])
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_by']);
    }

    public function test_a_card_cannot_combine_with_a_scanned_mirror_account(): void
    {
        [$me, , $shared] = $this->pair();
        $card = $this->card($me, '1234');

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, [
            'payment_method' => 'private_card',
            'card_id' => $card->id,
            'mirror_account_id' => Account::factory()->for($me)->createOne()->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['mirror_account_id']);
    }

    public function test_a_rule_stores_the_card_and_the_generator_copies_it(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $card = $this->cardOn(Account::factory()->for($anna)->createOne(), '1234');

        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'private_card')
            ->assertJsonPath('data.card_digits', '1234')
            ->assertJsonPath('data.paid_by', $anna->id);

        $rule = RecurringTransaction::query()->sole();
        self::assertSame($card->account_id, $rule->card_account_id);

        Artisan::call('ledger:generate-recurring');

        $booked = SharedTransaction::query()->sole();
        self::assertSame(SharedPaymentMethod::PrivateCard, $booked->payment_method);
        self::assertSame('1234', $booked->card_digits);
        self::assertSame($anna->id, $booked->paid_by);
        $mirror = Transaction::query()->sole();
        self::assertSame($card->account_id, $mirror->account_id);
        self::assertSame('card', $mirror->payment_method?->value);
        self::assertSame('1234', $mirror->card_digits);
    }

    public function test_the_generator_copies_private_transfer(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'private_transfer', 'paid_by' => $anna->id]))->assertCreated();

        Artisan::call('ledger:generate-recurring');

        self::assertSame(SharedPaymentMethod::PrivateTransfer, SharedTransaction::query()->sole()->payment_method);
        self::assertSame('transfer', Transaction::query()->sole()->payment_method?->value);
    }

    public function test_a_rule_without_a_method_books_cash(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, , $shared] = $this->pair();
        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared))
            ->assertCreated()->assertJsonPath('data.payment_method', 'cash');

        Artisan::call('ledger:generate-recurring');

        self::assertSame(SharedPaymentMethod::Cash, SharedTransaction::query()->sole()->payment_method);
    }

    public function test_an_archived_card_account_falls_back_to_cash_on_the_target_account(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $account = Account::factory()->for($anna)->createOne();
        $card = $this->cardOn($account, '1234');
        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))->assertCreated();
        $account->forceFill(['archived_at' => now()])->save();

        Artisan::call('ledger:generate-recurring');

        $booked = SharedTransaction::query()->sole();
        self::assertSame(SharedPaymentMethod::Cash, $booked->payment_method);
        self::assertNull($booked->card_digits);
        $mirror = Transaction::query()->sole();
        self::assertSame($this->main($anna)->id, $mirror->account_id);
        self::assertSame('cash', $mirror->payment_method?->value);
    }

    public function test_a_deleted_card_account_falls_back_to_cash(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$me, $anna, $shared] = $this->pair();
        $account = Account::factory()->for($anna)->createOne();
        $card = $this->cardOn($account, '1234');
        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))->assertCreated();
        $account->delete();

        Artisan::call('ledger:generate-recurring');

        self::assertNull(RecurringTransaction::query()->sole()->card_account_id);
        self::assertSame(SharedPaymentMethod::Cash, SharedTransaction::query()->sole()->payment_method);
    }

    public function test_a_card_rule_keeps_the_card_owner_as_payer_on_update(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $card = $this->card($anna, '1234');
        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'private_card', 'card_id' => $card->id]))->assertCreated();
        $rule = RecurringTransaction::query()->sole();

        $this->actingAs($me)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['paid_by' => $me->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_by']);
        $this->actingAs($me)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['paid_by' => $anna->id, 'description' => 'Neu'])->assertOk();

        self::assertSame($anna->id, $rule->refresh()->paid_by);
    }

    public function test_a_cash_rule_may_change_its_payer(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared))->assertCreated();
        $rule = RecurringTransaction::query()->sole();

        $this->actingAs($me)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['paid_by' => $anna->id])->assertOk();
    }

    public function test_rule_cards_are_validated_like_booking_cards(): void
    {
        [$me, , $shared] = $this->pair();
        $foreign = $this->card(User::factory()->createOne(), '1111');

        $this->actingAs($me)->postJson($this->ruleUrl($shared), $this->ruleBody($me, $shared, ['payment_method' => 'private_card', 'card_id' => $foreign->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['card_id']);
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

    private function main(User $user): Account
    {
        return Account::query()->where('user_id', $user->id)->where('is_main', true)->firstOrFail();
    }

    private function card(User $owner, string $digits, bool $archived = false): AccountCardDigit
    {
        return $this->cardOn(Account::factory()->for($owner)->createOne($archived ? ['archived_at' => now()] : []), $digits);
    }

    private function cardOn(Account $account, string $digits): AccountCardDigit
    {
        $card = new AccountCardDigit();
        $card->digits = $digits;
        $card->account_id = $account->id;
        $card->save();

        return $card;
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
            'type' => 'expense',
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
        return [
            ...$this->body($me, $shared),
            'interval' => 'monthly',
            'start_on' => '2026-03-10',
            ...$extra,
        ];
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
    private function pair(): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$me, $anna, $shared];
    }
}
