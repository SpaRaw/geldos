<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ConfirmSettlementPaymentAction;
use App\Actions\SharedAccounts\MarkSettlementPaymentPaidAction;
use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentAlreadyConfirmed;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentAlreadyPaid;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentNotPaid;
use App\Http\Controllers\Api\V1\SharedAccounts\ConfirmSettlementPaymentController;
use App\Http\Controllers\Api\V1\SharedAccounts\MarkSettlementPaymentPaidController;
use App\Http\Resources\Api\V1\SharedAccounts\SettlementPaymentResource;
use App\Models\Account;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\SharedTransactionShare;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\PaymentConfirmed;
use App\Notifications\PaymentMarkedPaid;
use App\Policies\SettlementPaymentPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(MarkSettlementPaymentPaidController::class)]
#[CoversClass(MarkSettlementPaymentPaidAction::class)]
#[CoversClass(ConfirmSettlementPaymentController::class)]
#[CoversClass(ConfirmSettlementPaymentAction::class)]
#[CoversClass(SettlementPaymentPolicy::class)]
#[CoversClass(SettlementPaymentAlreadyPaid::class)]
#[CoversClass(SettlementPaymentNotPaid::class)]
#[CoversClass(SettlementPaymentAlreadyConfirmed::class)]
#[CoversClass(SettlementPaymentResource::class)]
final class SettlementPaymentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->postJson('/api/v1/settlement-payments/1/paid')->assertUnauthorized();
        $this->postJson('/api/v1/settlement-payments/1/confirm')->assertUnauthorized();
    }

    public function test_the_payer_marks_a_payment_as_paid(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $a->paypal_me_name = 'anna';
        $a->save();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->travelTo('2026-10-31 12:00:00');

        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $payment->id,
                'from_user_id' => $b->id,
                'to_user_id' => $a->id,
                'amount_cents' => 1_500,
                'paid_at' => '2026-10-31T12:00:00+00:00',
                'confirmed_at' => null,
                'paypal_me_url' => 'https://paypal.me/anna/15.00EUR',
            ]]);

        $stored = SettlementPayment::query()->findOrFail($payment->id);
        self::assertSame('2026-10-31 12:00:00', $stored->paid_at?->format('Y-m-d H:i:s'));
        self::assertNull($stored->confirmed_at);
    }

    public function test_marking_paid_notifies_only_the_recipient(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        Notification::fake();

        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();

        Notification::assertSentTo(
            $a,
            PaymentMarkedPaid::class,
            static fn(PaymentMarkedPaid $n): bool => $n->type() === 'payment_marked_paid'
                && $n->toArray($a) === ['shared_account_id' => $shared->id, 'cents' => 1_500, 'by' => $b->username],
        );
        Notification::assertNotSentTo([$b, $c], PaymentMarkedPaid::class);
        Notification::assertCount(1);
    }

    public function test_rejected_mark_paid_requests_notify_nobody(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        Notification::fake();

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertForbidden();
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertUnprocessable();

        Notification::assertNothingSent();
    }

    public function test_confirming_notifies_only_the_payer(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        Notification::fake();

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();

        Notification::assertSentTo(
            $b,
            PaymentConfirmed::class,
            static fn(PaymentConfirmed $n): bool => $n->type() === 'payment_confirmed'
                && $n->toArray($b) === ['shared_account_id' => $shared->id, 'cents' => 1_500, 'by' => $a->username],
        );
        Notification::assertNotSentTo([$a, $c], PaymentConfirmed::class);
        Notification::assertCount(1);
    }

    public function test_rejected_confirm_requests_notify_nobody(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        Notification::fake();

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertUnprocessable();
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        Notification::fake();
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertForbidden();

        Notification::assertNothingSent();
    }

    public function test_only_the_payer_may_mark_a_payment_as_paid(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);

        foreach ([$a, $c, User::factory()->createOne()] as $notThePayer) {
            $this->actingAs($notThePayer)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertForbidden();
        }

        self::assertNull(SettlementPayment::query()->findOrFail($payment->id)->paid_at);
    }

    public function test_marking_a_paid_payment_again_is_a_localized_422_and_keeps_paid_at(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->travelTo('2026-10-31 12:00:00');
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        $this->travelTo('2026-11-01 08:00:00');

        $this->withHeader('Accept-Language', 'de')->postJson("/api/v1/settlement-payments/{$payment->id}/paid")
            ->assertUnprocessable()
            ->assertJsonPath('errors.payment.0', __('shared_accounts.payment_already_paid', [], 'de'));

        self::assertSame('2026-10-31 12:00:00', SettlementPayment::query()->findOrFail($payment->id)->paid_at?->format('Y-m-d H:i:s'));
    }

    public function test_marking_a_confirmed_payment_as_paid_is_a_422(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();

        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertUnprocessable();
    }

    public function test_a_former_member_may_neither_mark_paid_nor_confirm(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        $shared->members()->detach($a->id);

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertForbidden();
        self::assertNull(SettlementPayment::query()->findOrFail($payment->id)->confirmed_at);
    }

    public function test_a_former_member_payer_cannot_mark_paid(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $shared->members()->detach($b->id);

        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertForbidden();

        self::assertNull(SettlementPayment::query()->findOrFail($payment->id)->paid_at);
    }

    public function test_a_former_member_recipient_cannot_confirm_and_nothing_is_booked(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $b, $a, 1_500);
        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        $shared->members()->detach($b->id);

        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertForbidden();

        self::assertNull(SettlementPayment::query()->findOrFail($payment->id)->confirmed_at);
        self::assertSame(0, Transaction::query()->where('settlement_payment_id', $payment->id)->count());
    }

    public function test_confirming_twice_books_exactly_two_mirror_rows_and_one_notification(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        Notification::fake();

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();
        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertUnprocessable();

        self::assertSame(2, Transaction::query()->where('settlement_payment_id', $payment->id)->count());
        Notification::assertSentToTimes($b, PaymentConfirmed::class, 1);
    }

    public function test_mark_paid_and_confirm_are_throttled_per_user(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid");
        }
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertTooManyRequests();

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm");
        }
        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertTooManyRequests();
    }

    public function test_unknown_payments_are_404(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->postJson('/api/v1/settlement-payments/999999/paid')->assertNotFound();
        $this->actingAs($user)->postJson('/api/v1/settlement-payments/999999/confirm')->assertNotFound();
    }

    public function test_the_recipient_confirms_a_paid_payment(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        $this->travelTo('2026-11-02 09:30:00');

        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.id', $payment->id)
            ->assertJsonPath('data.confirmed_at', '2026-11-02T09:30:00+00:00')
            ->assertJsonPath('data.paid_at', static fn(mixed $paidAt): bool => is_string($paidAt));

        self::assertSame('2026-11-02 09:30:00', SettlementPayment::query()->findOrFail($payment->id)->confirmed_at?->format('Y-m-d H:i:s'));
    }

    public function test_only_the_recipient_may_confirm_a_payment(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();

        foreach ([$b, $c, User::factory()->createOne()] as $notTheRecipient) {
            $this->actingAs($notTheRecipient)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertForbidden();
        }

        self::assertNull(SettlementPayment::query()->findOrFail($payment->id)->confirmed_at);
    }

    public function test_confirming_before_paid_is_a_localized_422(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);

        $this->actingAs($a)->withHeader('Accept-Language', 'de')->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")
            ->assertUnprocessable()
            ->assertJsonPath('errors.payment.0', __('shared_accounts.payment_not_paid', [], 'de'));

        self::assertNull(SettlementPayment::query()->findOrFail($payment->id)->confirmed_at);
    }

    public function test_confirming_twice_is_a_localized_422_and_keeps_confirmed_at(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $payment = $this->openPayment($shared, $a, $b, 1_500);
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        $this->travelTo('2026-11-02 09:30:00');
        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();
        $this->travelTo('2026-11-03 10:00:00');

        $this->withHeader('Accept-Language', 'de')->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")
            ->assertUnprocessable()
            ->assertJsonPath('errors.payment.0', __('shared_accounts.payment_already_confirmed', [], 'de'));

        self::assertSame('2026-11-02 09:30:00', SettlementPayment::query()->findOrFail($payment->id)->confirmed_at?->format('Y-m-d H:i:s'));
    }

    public function test_one_confirmed_payment_moves_the_balances_and_leaves_the_other_open(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        $fromB = SettlementPayment::query()->where('from_user_id', $b->id)->sole();
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$fromB->id}/paid")->assertOk();
        $this->actingAs($a)->postJson("/api/v1/settlement-payments/{$fromB->id}/confirm")->assertOk();

        $this->actingAs($c)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertExactJson(['data' => [
                'members' => [
                    ['user_id' => $a->id, 'net_cents' => 3_000],
                    ['user_id' => $b->id, 'net_cents' => 0],
                    ['user_id' => $c->id, 'net_cents' => -3_000],
                ],
                'debts' => [
                    ['from_user_id' => $c->id, 'to_user_id' => $a->id, 'cents' => 3_000],
                ],
                'open_entry_count' => 0,
            ]]);
    }

    public function test_a_paid_but_unconfirmed_payment_does_not_change_the_balances(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        $fromB = SettlementPayment::query()->where('from_user_id', $b->id)->sole();
        $this->actingAs($b)->postJson("/api/v1/settlement-payments/{$fromB->id}/paid")->assertOk();

        $this->actingAs($c)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.members.0.net_cents', 6_000)
            ->assertJsonPath('data.members.1.net_cents', -3_000)
            ->assertJsonPath('data.members.2.net_cents', -3_000)
            ->assertJsonCount(2, 'data.debts');
    }

    public function test_after_every_payment_is_confirmed_all_nets_are_zero_and_a_new_settlement_is_allowed(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        foreach (SettlementPayment::query()->orderBy('id')->get() as $payment) {
            $this->actingAs(User::query()->findOrFail($payment->from_user_id))
                ->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
            $this->actingAs(User::query()->findOrFail($payment->to_user_id))
                ->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();
        }

        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertExactJson(['data' => [
                'members' => [
                    ['user_id' => $a->id, 'net_cents' => 0],
                    ['user_id' => $b->id, 'net_cents' => 0],
                    ['user_id' => $c->id, 'net_cents' => 0],
                ],
                'debts' => [],
                'open_entry_count' => 0,
            ]]);

        $this->book($shared, $b, 600, [$a->id => 200, $b->id => 200, $c->id => 200]);

        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")
            ->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.amount_cents', 200);
    }

    public function test_confirmed_payments_of_another_account_do_not_touch_these_balances(): void
    {
        [$a, $b, , $shared] = $this->trio();
        [$a2, $b2, , $other] = $this->trio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        $payment = $this->openPayment($other, $a2, $b2, 700);
        $this->actingAs($b2)->postJson("/api/v1/settlement-payments/{$payment->id}/paid")->assertOk();
        $this->actingAs($a2)->postJson("/api/v1/settlement-payments/{$payment->id}/confirm")->assertOk();

        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.members.0.net_cents', 1_000)
            ->assertJsonPath('data.members.1.net_cents', -1_000);
    }

    private function openPayment(SharedAccount $shared, User $recipient, User $payer, int $cents): SettlementPayment
    {
        $this->book($shared, $recipient, $cents, [$payer->id => $cents]);
        $this->actingAs($recipient)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        return SettlementPayment::query()
            ->where('from_user_id', $payer->id)
            ->where('to_user_id', $recipient->id)
            ->sole();
    }

    /**
     * @param array<int, int> $shares user id => share cents
     */
    private function book(SharedAccount $shared, User $payer, int $amount, array $shares): void
    {
        $transaction = SharedTransaction::factory()->createOne([
            'shared_account_id' => $shared->id,
            'created_by' => $payer->id,
            'paid_by' => $payer->id,
            'type' => TransactionType::Expense,
            'amount_cents' => $amount,
        ]);

        foreach ($shares as $userId => $cents) {
            $share = new SharedTransactionShare(['user_id' => $userId, 'share_cents' => $cents]);
            $share->shared_transaction_id = $transaction->id;
            $share->save();
        }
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
