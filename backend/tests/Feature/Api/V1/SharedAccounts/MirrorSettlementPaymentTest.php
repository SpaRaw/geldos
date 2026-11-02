<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\Dashboard\OwnShareLedger;
use App\Actions\SharedAccounts\ConfirmSettlementPaymentAction;
use App\Actions\SharedAccounts\MirrorSettlementPaymentAction;
use App\Actions\SharedAccounts\TargetAccountResolver;
use App\Domain\Ledger\TransactionType;
use App\Domain\Identity\Locale;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Http\Resources\Api\V1\Ledger\AccountTransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Policies\TransactionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(MirrorSettlementPaymentAction::class)]
#[CoversClass(ConfirmSettlementPaymentAction::class)]
#[CoversClass(TargetAccountResolver::class)]
#[CoversClass(TransactionPolicy::class)]
#[CoversClass(AccountTransactionResource::class)]
#[CoversClass(OwnShareLedger::class)]
#[CoversClass(SettlementPayment::class)]
#[CoversClass(Transaction::class)]
final class MirrorSettlementPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirming_books_an_expense_for_the_payer_and_a_refund_for_the_recipient(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);
        $this->travelTo('2026-11-02 09:30:00');

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();

        $expense = $this->booked($payment, TransactionType::Expense);
        self::assertSame($b->id, $expense->user_id);
        self::assertSame($this->main($b)->id, $expense->account_id);
        self::assertSame(3_000, $expense->amount_cents);
        self::assertSame('2026-11-02', $expense->booked_on->toDateString());
        self::assertSame("Ausgleich {$shared->name}", $expense->description);
        self::assertNull($expense->category_id);
        self::assertFalse($expense->is_refund);

        $income = $this->booked($payment, TransactionType::Income);
        self::assertSame($a->id, $income->user_id);
        self::assertSame($this->main($a)->id, $income->account_id);
        self::assertSame(3_000, $income->amount_cents);
        self::assertSame('2026-11-02', $income->booked_on->toDateString());
        self::assertSame("Ausgleich {$shared->name}", $income->description);
        self::assertNull($income->category_id);
        self::assertTrue($income->is_refund);
    }

    public function test_the_description_follows_the_locale_of_the_account_owner(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $b->locale = Locale::En;
        $b->save();
        $payment = $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();

        self::assertSame("Settlement {$shared->name}", $this->booked($payment, TransactionType::Expense)->description);
        self::assertSame("Ausgleich {$shared->name}", $this->booked($payment, TransactionType::Income)->description);
    }

    public function test_each_side_books_into_its_chosen_target_account(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payerTarget = Account::factory()->for($b)->createOne();
        $recipientTarget = Account::factory()->for($a)->createOne();
        $shared->members()->updateExistingPivot($b->id, ['target_account_id' => $payerTarget->id]);
        $shared->members()->updateExistingPivot($a->id, ['target_account_id' => $recipientTarget->id]);
        $payment = $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();

        self::assertSame($payerTarget->id, $this->booked($payment, TransactionType::Expense)->account_id);
        self::assertSame($recipientTarget->id, $this->booked($payment, TransactionType::Income)->account_id);
    }

    public function test_the_booking_day_is_the_confirm_day_in_berlin(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);
        $this->travelTo('2026-11-02 23:30:00');

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();

        self::assertSame('2026-11-03', $this->booked($payment, TransactionType::Expense)->booked_on->toDateString());
        self::assertSame('2026-11-03', $this->booked($payment, TransactionType::Income)->booked_on->toDateString());
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_spec_example_every_member_ends_at_minus_their_own_share(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->dinner($shared, payer: $a, members: [$a, $b, $c], cents: 9_000, date: '2026-05-04');
        self::assertSame(-9_000, $this->net($this->main($a)));
        self::assertSame(0, $this->net($this->main($b)));

        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        $this->travelTo('2026-05-20 10:00:00');

        foreach ([$b, $c] as $payer) {
            $payment = $this->paymentBetween($payer, $a);
            $this->actingAs($payer)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
            self::assertSame(0, $this->net($this->main($payer)), 'paying out is no booking before the recipient confirms');
            $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();
        }

        self::assertSame(-3_000, $this->net($this->main($a)));
        self::assertSame(-3_000, $this->net($this->main($b)));
        self::assertSame(-3_000, $this->net($this->main($c)));
    }

    public function test_refunds_and_settlement_expenses_count_neither_in_the_dashboard_nor_in_the_stats(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $category = $this->dinner($shared, payer: $a, members: [$a, $b, $c], cents: 9_000, date: '2026-05-04');
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        $this->travelTo('2026-05-20 10:00:00');

        foreach ([$b, $c] as $payer) {
            $payment = $this->paymentBetween($payer, $a);
            $this->actingAs($payer)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
            $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();
        }

        $this->actingAs($a)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 0)
            ->assertJsonPath('data.expense_cents', 3_000)
            ->assertJsonPath('data.free_cents', -3_000);
        $this->actingAs($b)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 0)
            ->assertJsonPath('data.expense_cents', 3_000)
            ->assertJsonPath('data.free_cents', -3_000);

        $this->actingAs($a)->getJson('/api/v1/stats/categories?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertExactJson(['data' => [
                'income' => [],
                'expense' => [['category' => ['id' => $category->id, 'name' => $category->name], 'cents' => 3_000]],
            ]]);
        $this->actingAs($b)->getJson('/api/v1/stats/categories?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertExactJson(['data' => [
                'income' => [],
                'expense' => [['category' => ['id' => $category->id, 'name' => $category->name], 'cents' => 3_000]],
            ]]);
    }

    public function test_a_linked_row_with_a_category_is_excluded_from_the_stats_too(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);
        $category = Category::factory()->createOne();

        foreach ([[$a, TransactionType::Income], [$b, TransactionType::Expense]] as [$user, $type]) {
            $row = Transaction::factory()->for($user)->createOne([
                'account_id' => $this->main($user)->id,
                'type' => $type,
                'amount_cents' => 3_000,
                'booked_on' => '2026-05-20',
                'category_id' => $category->id,
            ]);
            $row->settlement_payment_id = $payment->id;
            $row->save();
        }

        $this->actingAs($a)->getJson('/api/v1/stats/categories?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertJsonCount(0, 'data.income');
        $this->actingAs($b)->getJson('/api/v1/stats/categories?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertJsonCount(1, 'data.expense')
            ->assertJsonPath('data.expense.0.cents', 3_000);
        $this->actingAs($a)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 0);
        $this->actingAs($b)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.expense_cents', 3_000);
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_a_payment_that_is_only_marked_as_paid_books_nothing(): void
    {
        [$a, $b, , $shared] = $this->trio();

        $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);

        self::assertSame(0, Transaction::query()->whereNotNull('settlement_payment_id')->count());
        self::assertSame(0, $this->net($this->main($b)));
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_confirming_twice_books_nothing_a_second_time(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);
        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertUnprocessable();

        self::assertSame(2, Transaction::query()->where('settlement_payment_id', $payment->id)->count());
        self::assertSame(-3_000, $this->net($this->main($b)));
    }

    public function test_a_failing_booking_leaves_the_payment_unconfirmed_and_books_nothing(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);
        Account::query()->where('user_id', $a->id)->delete();

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertNotFound();

        self::assertSame(0, Transaction::query()->whereNotNull('settlement_payment_id')->count());
        self::assertNull(SettlementPayment::query()->findOrFail($payment->id)->confirmed_at);
    }

    public function test_the_booked_rows_cannot_be_edited_or_deleted(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);
        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();

        foreach ([[$b, TransactionType::Expense], [$a, TransactionType::Income]] as [$owner, $type]) {
            $row = $this->booked($payment, $type);

            $this->actingAs($owner)->patchJson("/api/v1/transactions/{$row->id}", ['amount_cents' => 1])->assertForbidden();
            $this->actingAs($owner)->deleteJson("/api/v1/transactions/{$row->id}")->assertForbidden();

            self::assertSame(3_000, Transaction::query()->findOrFail($row->id)->amount_cents);
        }
    }

    public function test_the_account_list_marks_the_refund_and_locks_the_rows(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->paidPayment($shared, payer: $a, members: [$a, $b], cents: 6_000, from: $b, to: $a);
        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();
        $refund = $this->booked($payment, TransactionType::Income);
        $expense = $this->booked($payment, TransactionType::Expense);

        $this->actingAs($a)->getJson("/api/v1/accounts/{$this->main($a)->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.id', $refund->id)
            ->assertJsonPath('data.0.is_refund', true)
            ->assertJsonPath('data.0.can_edit', false)
            ->assertJsonPath('data.0.type', 'income')
            ->assertJsonPath('data.0.category', null);
        $this->actingAs($b)->getJson("/api/v1/accounts/{$this->main($b)->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.id', $expense->id)
            ->assertJsonPath('data.0.is_refund', false)
            ->assertJsonPath('data.0.can_edit', false)
            ->assertJsonPath('data.0.type', 'expense');
    }

    public function test_ordinary_income_is_no_refund(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->main()->for($user)->createOne();
        Transaction::factory()->for($user)->income()->createOne(['account_id' => $account->id]);

        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.is_refund', false)
            ->assertJsonPath('data.0.can_edit', true);
    }

    /**
     * @throws MoneyOverflow
     */
    private function net(Account $account): int
    {
        return $account->balance()->cents() - $account->opening_balance_cents;
    }

    private function main(User $user): Account
    {
        return $user->accounts()->where('is_main', true)->firstOrFail();
    }

    private function booked(SettlementPayment $payment, TransactionType $type): Transaction
    {
        return Transaction::query()
            ->where('settlement_payment_id', $payment->id)
            ->where('type', $type->value)
            ->sole();
    }

    private function paymentBetween(User $from, User $to): SettlementPayment
    {
        return SettlementPayment::query()
            ->where('from_user_id', $from->id)
            ->where('to_user_id', $to->id)
            ->sole();
    }

    /**
     * Books a shared expense, settles the account and lets `$from` mark the payment to `$to` as paid. The payment is
     * unconfirmed.
     *
     * @param list<User> $members
     */
    private function paidPayment(SharedAccount $shared, User $payer, array $members, int $cents, User $from, User $to): SettlementPayment
    {
        $this->dinner($shared, $payer, $members, $cents, '2026-05-04');
        $this->actingAs($payer)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        $payment = $this->paymentBetween($from, $to);
        $this->actingAs($from)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();

        return $payment;
    }

    /**
     * Books an equally split shared expense through the API, so the payer's mirror row exists.
     *
     * @param list<User> $members
     */
    private function dinner(SharedAccount $shared, User $payer, array $members, int $cents, string $date): Category
    {
        $category = Category::factory()->createOne();

        $this->actingAs($payer)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => $cents,
            'booked_on' => $date,
            'description' => 'Dinner',
            'category_id' => $category->id,
            'paid_by' => $payer->id,
            'split' => [
                'mode' => 'equal',
                'participants' => array_map(static fn(User $member): array => ['user_id' => $member->id], $members),
            ],
        ])->assertCreated();

        return $category;
    }

    /**
     * @return array{User, User, User, SharedAccount}
     */
    private function trio(): array
    {
        $a = User::factory()->createOne();
        $b = User::factory()->createOne();
        $c = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$a, $b, $c] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$a, $b, $c, $shared];
    }
}
