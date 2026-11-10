<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ListSettlementPaymentsAction;
use App\Actions\SharedAccounts\StoreSettlementAction;
use App\Actions\SharedAccounts\TriggerSettlementAction;
use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\SettlementMode;
use App\Http\Controllers\Api\V1\SharedAccounts\ListSettlementPaymentsController;
use App\Http\Controllers\Api\V1\SharedAccounts\TriggerSettlementController;
use App\Http\Resources\Api\V1\SharedAccounts\SettlementPaymentResource;
use App\Models\Settlement;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\SharedTransactionShare;
use App\Models\User;
use App\Notifications\SettlementCalculated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(TriggerSettlementController::class)]
#[CoversClass(TriggerSettlementAction::class)]
#[CoversClass(StoreSettlementAction::class)]
#[CoversClass(ListSettlementPaymentsController::class)]
#[CoversClass(ListSettlementPaymentsAction::class)]
#[CoversClass(SettlementPaymentResource::class)]
#[CoversClass(Settlement::class)]
#[CoversClass(SettlementPayment::class)]
final class SettlementApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->postJson('/api/v1/shared-accounts/1/settlements')->assertUnauthorized();
        $this->getJson('/api/v1/shared-accounts/1/settlement-payments')->assertUnauthorized();
    }

    public function test_a_member_triggers_a_settlement_with_the_minimizer_payments(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);

        $this->actingAs($b)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")
            ->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.from_user_id', $b->id)
            ->assertJsonPath('data.0.to_user_id', $a->id)
            ->assertJsonPath('data.0.amount_cents', 3_000)
            ->assertJsonPath('data.0.paid_at', null)
            ->assertJsonPath('data.0.confirmed_at', null)
            ->assertJsonPath('data.1.from_user_id', $c->id)
            ->assertJsonPath('data.1.to_user_id', $a->id)
            ->assertJsonPath('data.1.amount_cents', 3_000);

        $settlement = Settlement::query()->sole();
        self::assertSame($shared->id, $settlement->shared_account_id);
        self::assertSame($b->id, $settlement->triggered_by);
        self::assertSame(2, SettlementPayment::query()->where('settlement_id', $settlement->id)->count());
    }

    public function test_a_manual_run_notifies_the_other_members_once(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);
        Notification::fake();

        $this->actingAs($b)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        foreach ([$a, $c] as $member) {
            Notification::assertSentToTimes($member, SettlementCalculated::class, 1);
            Notification::assertSentTo(
                $member,
                SettlementCalculated::class,
                static fn(SettlementCalculated $n): bool => $n->type() === 'settlement_calculated'
                    && $n->toArray($member) === ['shared_account_id' => $shared->id, 'name' => $shared->name],
            );
        }
        Notification::assertNotSentTo($b, SettlementCalculated::class);
        Notification::assertCount(2);
    }

    public function test_a_rejected_manual_run_notifies_nobody(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        Notification::fake();

        $this->actingAs(User::factory()->createOne())->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertForbidden();
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        Notification::fake();
        $this->actingAs($b)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertUnprocessable();

        Notification::assertNothingSent();
    }

    public function test_the_trigger_works_in_both_settlement_modes(): void
    {
        foreach ([SettlementMode::Manual, SettlementMode::Automatic] as $mode) {
            [$a, $b, , $shared] = $this->trio();
            $shared->settlement_mode = $mode;
            $shared->save();
            $this->book($shared, $a, 1_000, [$b->id => 1_000]);

            $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        }
    }

    public function test_non_members_get_403_and_unknown_accounts_404(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);

        $outsider = User::factory()->createOne();
        $this->actingAs($outsider)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertForbidden();
        $this->actingAs($outsider)->postJson('/api/v1/shared-accounts/999999/settlements')->assertNotFound();
        self::assertSame(0, Settlement::query()->count());
    }

    public function test_a_settlement_closes_the_open_book_and_freezes_the_members(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $closed = $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);
        [$a2, $b2, , $other] = $this->trio();
        $foreign = $this->book($other, $a2, 1_000, [$b2->id => 1_000]);

        $this->actingAs($b)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        $settlement = Settlement::query()->where('shared_account_id', $shared->id)->sole();
        self::assertSame($settlement->id, $closed->refresh()->settlement_id);
        self::assertNull($foreign->refresh()->settlement_id);
        self::assertSame([$a->id, $b->id, $c->id], $settlement->members()->pluck('users.id')->all());
        $this->actingAs($b)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.members.0.net_cents', 0)
            ->assertJsonPath('data.members.1.net_cents', 0)
            ->assertJsonPath('data.members.2.net_cents', 0)
            ->assertJsonPath('data.debts', []);
    }

    public function test_a_booking_after_the_settlement_starts_the_next_open_book(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        $next = $this->book($shared, $b, 400, [$a->id => 400]);

        self::assertNull($next->refresh()->settlement_id);
        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.members.0.net_cents', -400)
            ->assertJsonPath('data.members.1.net_cents', 400);
    }

    public function test_a_book_without_debts_or_rows_still_closes_with_zero_payments(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")
            ->assertCreated()
            ->assertExactJson(['data' => []]);

        $this->book($shared, $a, 2_000, [$a->id => 1_000, $b->id => 1_000]);
        $this->book($shared, $b, 2_000, [$a->id => 1_000, $b->id => 1_000]);
        $this->actingAs($b)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")
            ->assertCreated()
            ->assertExactJson(['data' => []]);

        self::assertSame(2, Settlement::query()->count());
        self::assertSame(0, SettlementPayment::query()->count());
        self::assertSame(2, SharedTransaction::query()->whereNotNull('settlement_id')->count());
    }

    public function test_open_payments_block_a_new_settlement(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        $this->actingAs($b)->withHeader('Accept-Language', 'de')
            ->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")
            ->assertUnprocessable()
            ->assertJsonPath('errors.settlement.0', __('shared_accounts.open_settlement_payments', [], 'de'));
        self::assertSame(1, Settlement::query()->count());
    }

    public function test_open_payments_of_another_account_do_not_block(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        [$a2, $b2, , $other] = $this->trio();
        $this->book($other, $a2, 1_000, [$b2->id => 1_000]);
        $this->actingAs($a2)->postJson("/api/v1/shared-accounts/{$other->id}/settlements")->assertCreated();

        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
    }

    public function test_confirmed_payments_do_not_block(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        SettlementPayment::query()->update(['paid_at' => now(), 'confirmed_at' => now()]);
        $this->book($shared, $a, 500, [$b->id => 500]);

        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")
            ->assertCreated()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount_cents', 500);
    }

    public function test_members_list_the_open_payments_with_paypal_urls(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $a->paypal_me_name = 'anna';
        $a->save();
        $this->book($shared, $a, 9_050, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_050]);
        $this->actingAs($b)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        $payment = SettlementPayment::query()->where('from_user_id', $c->id)->sole();

        $this->actingAs($c)->getJson("/api/v1/shared-accounts/{$shared->id}/settlement-payments")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', [
                'id' => $payment->id,
                'from_user_id' => $c->id,
                'to_user_id' => $a->id,
                'amount_cents' => 3_050,
                'paid_at' => null,
                'confirmed_at' => null,
                'paypal_me_url' => 'https://paypal.me/anna/30.50EUR',
            ]);
    }

    public function test_paypal_url_is_null_without_a_paypal_me_name(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);

        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")
            ->assertCreated()
            ->assertJsonPath('data.0.paypal_me_url', null)
            ->assertJsonPath('data.0.amount_cents', 1_000);
    }

    public function test_confirmed_payments_and_other_accounts_are_not_listed(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->book($shared, $a, 1_000, [$b->id => 1_000]);
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        [$a2, $b2, , $other] = $this->trio();
        $this->book($other, $a2, 500, [$b2->id => 500]);
        $this->actingAs($a2)->postJson("/api/v1/shared-accounts/{$other->id}/settlements")->assertCreated();

        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/settlement-payments")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount_cents', 1_000);

        SettlementPayment::query()
            ->whereHas('settlement', static fn($query) => $query->where('shared_account_id', $shared->id))
            ->update(['confirmed_at' => now()]);

        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/settlement-payments")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_listing_denies_non_members_and_unknown_accounts(): void
    {
        [, , , $shared] = $this->trio();
        $outsider = User::factory()->createOne();

        $this->actingAs($outsider)->getJson("/api/v1/shared-accounts/{$shared->id}/settlement-payments")->assertForbidden();
        $this->actingAs($outsider)->getJson('/api/v1/shared-accounts/999999/settlement-payments')->assertNotFound();
    }

    public function test_listing_is_paginated_and_per_page_is_capped(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
        $url = "/api/v1/shared-accounts/{$shared->id}/settlement-payments";

        $this->getJson("{$url}?per_page=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.from_user_id', $b->id)
            ->assertJsonStructure(['links' => ['next']]);
        $this->getJson("{$url}?per_page=1&page=2")
            ->assertOk()
            ->assertJsonPath('data.0.from_user_id', $c->id);
        $this->getJson("{$url}?per_page=101")->assertUnprocessable();
        $this->getJson("{$url}?per_page=0")->assertUnprocessable();
    }

    public function test_listing_does_not_query_per_payment(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $a->paypal_me_name = 'anna';
        $a->save();
        $this->book($shared, $a, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);
        $this->actingAs($a)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        DB::enableQueryLog();
        $this->getJson("/api/v1/shared-accounts/{$shared->id}/settlement-payments")->assertOk()->assertJsonCount(2, 'data');

        self::assertCount(5, DB::getQueryLog());
    }

    /**
     * @param array<int, int> $shares user id => share cents
     */
    private function book(SharedAccount $shared, User $payer, int $amount, array $shares): SharedTransaction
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

        return $transaction;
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
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$a, $b, $c, $shared];
    }
}
