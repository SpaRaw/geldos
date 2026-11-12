<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Ledger;

use App\Domain\Ledger\Exceptions\BookIsClosed;
use App\Domain\Ledger\TransactionType;
use App\Models\Account;
use App\Models\AccountClosing;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(BookIsClosed::class)]
final class ClosedBookTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_of_a_closed_row_is_rejected(): void
    {
        [$user, $transaction] = $this->closedRow();

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transaction->id}", ['amount_cents' => 5])
            ->assertUnprocessable()
            ->assertJsonPath('errors.transaction.0', __('ledger.book_closed'));

        self::assertSame(1_250, $transaction->refresh()->amount_cents);
    }

    public function test_delete_of_a_closed_row_is_rejected(): void
    {
        [$user, $transaction] = $this->closedRow();

        $this->actingAs($user)
            ->deleteJson("/api/v1/transactions/{$transaction->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', __('ledger.book_closed'));

        self::assertModelExists($transaction);
    }

    public function test_the_counter_side_of_a_transfer_closes_the_row_too(): void
    {
        $user = User::factory()->createOne();
        $from = Account::factory()->for($user)->createOne();
        $to = Account::factory()->for($user)->createOne();
        $closing = AccountClosing::query()->forceCreate(['account_id' => $to->id, 'period' => '2026-11-01', 'balance_cents' => 0]);
        $transfer = Transaction::factory()->createOne([
            'account_id' => $from->id,
            'user_id' => $user->id,
            'counter_account_id' => $to->id,
            'type' => TransactionType::Transfer,
            'category_id' => null,
            'counter_account_closing_id' => $closing->id,
        ]);

        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transfer->id}", ['amount_cents' => 5])
            ->assertUnprocessable()
            ->assertJsonPath('message', __('ledger.book_closed'));
        $this->actingAs($user)->deleteJson("/api/v1/transactions/{$transfer->id}")->assertUnprocessable();
        $this->actingAs($user)->getJson("/api/v1/accounts/{$from->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.closed', true);
    }

    public function test_an_open_row_is_still_editable_and_flagged_open(): void
    {
        $user = User::factory()->createOne();
        $transaction = Transaction::factory()->createOne(['user_id' => $user->id]);

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transaction->id}", ['amount_cents' => 5])
            ->assertOk()
            ->assertJsonPath('data.closed', false)
            ->assertJsonPath('data.can_edit', true);
        $this->actingAs($user)->deleteJson("/api/v1/transactions/{$transaction->id}")->assertNoContent();
    }

    public function test_a_closed_row_reports_closed_and_not_editable(): void
    {
        [$user, $transaction] = $this->closedRow();

        $this->actingAs($user)
            ->getJson("/api/v1/accounts/{$transaction->account_id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.closed', true)
            ->assertJsonPath('data.0.can_edit', false);
    }

    /**
     * @return array{User, Transaction}
     */
    private function closedRow(): array
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $closing = AccountClosing::query()->forceCreate(['account_id' => $account->id, 'period' => '2026-11-01', 'balance_cents' => 0]);
        $transaction = Transaction::factory()->createOne([
            'account_id' => $account->id,
            'user_id' => $user->id,
            'account_closing_id' => $closing->id,
        ]);

        return [$user, $transaction];
    }
}
