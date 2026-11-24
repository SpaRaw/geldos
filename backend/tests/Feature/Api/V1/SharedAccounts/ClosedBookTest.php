<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ClaimSharedTransactionAction;
use App\Actions\SharedAccounts\DeleteSharedTransactionAction;
use App\Actions\SharedAccounts\EditSharedTransaction;
use App\Actions\SharedAccounts\ReleaseSharedTransactionClaimAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionWithSplitAction;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitMode;
use App\Domain\SharedAccounts\SplitParticipant;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\Settlement;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * ABS-03: the bookings of a closed book never change; a correction is a new booking in the open book.
 */
#[CoversClass(BookClosed::class)]
#[CoversClass(UpdateSharedTransactionAction::class)]
#[CoversClass(UpdateSharedTransactionWithSplitAction::class)]
#[CoversClass(EditSharedTransaction::class)]
#[CoversClass(DeleteSharedTransactionAction::class)]
#[CoversClass(ClaimSharedTransactionAction::class)]
#[CoversClass(ReleaseSharedTransactionClaimAction::class)]
#[CoversClass(SharedTransactionResource::class)]
#[CoversClass(SharedTransaction::class)]
final class ClosedBookTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_closed_booking_cannot_be_edited(): void
    {
        [$me, , $shared] = $this->pair();
        $booking = $this->book($shared, $me);

        $this->actingAs($me)->withHeader('Accept-Language', 'de')
            ->patchJson($this->url($shared, $booking), ['description' => 'Neu'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.book.0', __('shared_accounts.book_closed', [], 'de'));

        self::assertNotSame('Neu', $booking->refresh()->description);
    }

    public function test_a_closed_booking_cannot_be_deleted(): void
    {
        [$me, , $shared] = $this->pair();
        $booking = $this->book($shared, $me);

        $this->actingAs($me)->deleteJson($this->url($shared, $booking))
            ->assertUnprocessable()
            ->assertJsonPath('errors.book.0', __('shared_accounts.book_closed', [], 'de'));

        $this->assertDatabaseHas('shared_transactions', ['id' => $booking->id]);
    }

    public function test_a_closed_booking_cannot_be_claimed(): void
    {
        [, $anna, $shared] = $this->pair();
        $booking = $this->book($shared, $anna, ['paid_by' => null]);

        $this->actingAs($anna)->postJson($this->url($shared, $booking) . '/claim')
            ->assertUnprocessable()
            ->assertJsonPath('errors.book.0', __('shared_accounts.book_closed', [], 'de'));

        self::assertNull($booking->refresh()->paid_by);
    }

    public function test_a_claim_in_a_closed_book_cannot_be_released(): void
    {
        [$me, , $shared] = $this->pair();
        $booking = $this->book($shared, $me, ['claimed_at' => CarbonImmutable::now()]);

        $this->actingAs($me)->deleteJson($this->url($shared, $booking) . '/claim')
            ->assertUnprocessable()
            ->assertJsonPath('errors.book.0', __('shared_accounts.book_closed', [], 'de'));

        self::assertSame($me->id, $booking->refresh()->paid_by);
    }

    public function test_the_other_members_stay_forbidden_on_a_closed_booking(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $booking = $this->book($shared, $me);

        $this->actingAs($anna)->patchJson($this->url($shared, $booking), ['description' => 'Neu'])->assertForbidden();
        $this->actingAs($anna)->deleteJson($this->url($shared, $booking))->assertForbidden();
    }

    public function test_the_resource_marks_closed_bookings_and_withdraws_the_edit_right(): void
    {
        [$me, , $shared] = $this->pair();
        $closed = $this->book($shared, $me);
        $open = $this->book($shared, $me, ['settlement_id' => null]);

        $response = $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/transactions")->assertOk();

        $rows = $response->collect('data');
        $closedFlags = $rows->pluck('closed', 'id');
        $canEdit = $rows->pluck('can_edit', 'id');
        $canRelease = $rows->pluck('can_release', 'id');
        self::assertTrue($closedFlags->get($closed->id));
        self::assertFalse($closedFlags->get($open->id));
        self::assertFalse($canEdit->get($closed->id));
        self::assertTrue($canEdit->get($open->id));
        self::assertFalse($canRelease->get($closed->id));
    }

    public function test_a_booking_of_the_open_book_still_changes(): void
    {
        [$me, , $shared] = $this->pair();
        $open = $this->book($shared, $me, ['settlement_id' => null]);

        $this->actingAs($me)->patchJson($this->url($shared, $open), ['description' => 'Neu'])->assertOk();
        $this->actingAs($me)->deleteJson($this->url($shared, $open))->assertNoContent();
    }

    public function test_a_recurring_rule_stays_editable_while_its_generated_booking_is_protected(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = RecurringTransaction::factory()
            ->forShared($shared, $me, new Split(SplitMode::Equal, [SplitParticipant::equalShare($me->id), SplitParticipant::equalShare($anna->id)]))
            ->createOne(['user_id' => $me->id]);
        $booking = $this->book($shared, $me, ['recurring_transaction_id' => $rule->id]);

        $this->actingAs($me)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['description' => 'Miete'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Miete');
        $this->actingAs($me)->patchJson($this->url($shared, $booking), ['description' => 'Miete'])->assertUnprocessable();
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

    /**
     * @param array{paid_by?: null, claimed_at?: CarbonImmutable, settlement_id?: null, recurring_transaction_id?: int} $attributes
     */
    private function book(SharedAccount $shared, User $creator, array $attributes = []): SharedTransaction
    {
        $settlement = new Settlement();
        $settlement->shared_account_id = $shared->id;
        $settlement->save();

        $booking = SharedTransaction::factory()->createOne([
            'shared_account_id' => $shared->id,
            'created_by' => $creator->id,
            'paid_by' => $creator->id,
            'settlement_id' => $settlement->id,
            'amount_cents' => 1_000,
            ...$attributes,
        ]);
        $booking->shares()->createMany(
            $shared->members()->orderBy('users.id')->get()->map(static fn(User $member): array => [
                'user_id' => $member->id,
                'share_cents' => 500,
                'input_value' => null,
            ])->all(),
        );

        return $booking;
    }

    private function url(SharedAccount $shared, SharedTransaction $booking): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/transactions/{$booking->id}";
    }
}
