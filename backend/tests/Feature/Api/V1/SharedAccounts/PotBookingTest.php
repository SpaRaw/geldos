<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ComputePotBalanceAction;
use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Actions\SharedAccounts\DeleteSharedTransactionAction;
use App\Actions\SharedAccounts\EnsurePotIsActive;
use App\Actions\SharedAccounts\UpdateSharedTransactionAction;
use App\Models\Account;
use App\Models\Category;
use App\Models\SharedAccount;
use App\Models\SharedPot;
use App\Models\SharedTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\SharedTransactionAdded;
use App\Notifications\SharedTransactionOpened;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * GEM-17, GEM-20: expenses and income booked from the shared pot move its balance and nothing else.
 */
#[CoversClass(CreateSharedTransactionAction::class)]
#[CoversClass(UpdateSharedTransactionAction::class)]
#[CoversClass(DeleteSharedTransactionAction::class)]
#[CoversClass(ComputePotBalanceAction::class)]
#[CoversClass(EnsurePotIsActive::class)]
final class PotBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_book_from_the_pot(): void
    {
        [, , $shared] = $this->pair();

        $this->postJson($this->entriesUrl($shared), ['paid_from_pot' => true])->assertUnauthorized();
    }

    public function test_non_members_cannot_book_from_the_pot(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $stranger = User::factory()->createOne();

        $this->actingAs($stranger)
            ->postJson($this->entriesUrl($shared), $this->payload([$me, $anna]))
            ->assertForbidden();
    }

    public function test_an_expense_from_the_pot_lowers_the_balance_and_nothing_else(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 200_000);

        $this->actingAs($me)
            ->postJson($this->entriesUrl($shared), $this->payload([$me, $anna], ['amount_cents' => 120_000]))
            ->assertCreated()
            ->assertJsonPath('data.paid_from_pot', true)
            ->assertJsonPath('data.paid_by', null)
            ->assertJsonPath('data.can_claim', false);

        $this->assertBalance($me, $shared, 80_000);
        self::assertSame(0, Transaction::query()->count());
        $this->assertNoDebt($me, $shared);
    }

    public function test_income_into_the_pot_raises_the_balance(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 1_000);

        $this->actingAs($me)
            ->postJson($this->entriesUrl($shared), $this->payload([$me, $anna], ['type' => 'income', 'amount_cents' => 500]))
            ->assertCreated()
            ->assertJsonPath('data.paid_from_pot', true);

        $this->assertBalance($me, $shared, 1_500);
        self::assertSame(0, Transaction::query()->count());
    }

    public function test_a_payer_together_with_the_pot_is_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)
            ->postJson($this->entriesUrl($shared), $this->payload([$me, $anna], ['paid_by' => $me->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_by']);

        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_the_pot_flag_must_be_a_boolean(): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)
            ->postJson($this->entriesUrl($shared), $this->payload([$me, $anna], ['paid_from_pot' => 'yes']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_from_pot']);
    }

    public function test_booking_needs_an_active_pot(): void
    {
        [$me, $anna, $withoutPot] = $this->pair(withPot: false);
        [$other, $ben, $deactivated] = $this->pair();
        SharedPot::query()->where('shared_account_id', $deactivated->id)->update(['deactivated_at' => now()]);

        $this->actingAs($me)
            ->postJson($this->entriesUrl($withoutPot), $this->payload([$me, $anna]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);
        $this->actingAs($other)
            ->postJson($this->entriesUrl($deactivated), $this->payload([$other, $ben]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);

        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_the_balance_may_go_negative(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 100);

        $this->actingAs($me)
            ->postJson($this->entriesUrl($shared), $this->payload([$me, $anna], ['amount_cents' => 500]))
            ->assertCreated();

        $this->assertBalance($me, $shared, -400);
    }

    public function test_the_creator_moves_an_open_entry_to_the_pot(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 2_000);
        $entry = $this->book($me, $shared, $this->payload([$me, $anna], ['paid_from_pot' => false, 'paid_by' => null]));
        self::assertTrue($entry->isOpen());

        $this->actingAs($me)
            ->patchJson($this->entryUrl($shared, $entry), ['paid_from_pot' => true])
            ->assertOk()
            ->assertJsonPath('data.paid_from_pot', true);

        self::assertFalse($entry->refresh()->isOpen());
        $this->assertBalance($me, $shared, 1_000);
    }

    public function test_moving_an_entry_with_a_payer_to_the_pot_removes_its_mirror(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 2_000);
        $entry = $this->book($me, $shared, $this->payload([$me, $anna], ['paid_from_pot' => false, 'paid_by' => $me->id]));
        self::assertSame(1, Transaction::query()->count());

        $this->actingAs($me)
            ->patchJson($this->entryUrl($shared, $entry), ['paid_from_pot' => true])
            ->assertOk()
            ->assertJsonPath('data.paid_from_pot', true)
            ->assertJsonPath('data.paid_by', null);

        self::assertSame(0, Transaction::query()->count());
        $this->assertBalance($me, $shared, 1_000);
        $this->assertNoDebt($me, $shared);
    }

    public function test_setting_a_payer_moves_an_entry_out_of_the_pot_and_adds_its_mirror(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 2_000);
        $entry = $this->book($me, $shared, $this->payload([$me, $anna]));

        $this->actingAs($me)
            ->patchJson($this->entryUrl($shared, $entry), ['paid_by' => $me->id])
            ->assertOk()
            ->assertJsonPath('data.paid_from_pot', false)
            ->assertJsonPath('data.paid_by', $me->id);

        self::assertSame(1, Transaction::query()->count());
        $this->assertBalance($me, $shared, 2_000);
    }

    public function test_opening_the_payer_of_a_pot_expense_makes_it_an_open_entry(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 2_000);
        $entry = $this->book($me, $shared, $this->payload([$me, $anna]));

        $this->actingAs($me)
            ->patchJson($this->entryUrl($shared, $entry), ['paid_by' => null])
            ->assertOk()
            ->assertJsonPath('data.paid_from_pot', false);

        self::assertTrue($entry->refresh()->isOpen());
        $this->assertBalance($me, $shared, 2_000);
    }

    public function test_pot_income_cannot_become_an_open_entry(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $entry = $this->book($me, $shared, $this->payload([$me, $anna], ['type' => 'income']));

        $this->actingAs($me)
            ->patchJson($this->entryUrl($shared, $entry), ['paid_from_pot' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_by']);

        self::assertTrue($entry->refresh()->paid_from_pot);
    }

    public function test_a_claimed_entry_stays_fixed(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $entry = $this->book($me, $shared, $this->payload([$me, $anna], ['paid_from_pot' => false, 'paid_by' => null]));
        $this->actingAs($anna)->postJson($this->entryUrl($shared, $entry) . '/claim')->assertOk();

        $this->actingAs($anna)
            ->patchJson($this->entryUrl($shared, $entry), ['paid_from_pot' => true])
            ->assertUnprocessable();

        $entry->refresh();
        self::assertFalse($entry->paid_from_pot);
        self::assertSame($anna->id, $entry->paid_by);
    }

    public function test_only_the_creator_edits_and_deletes_a_pot_entry(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $entry = $this->book($me, $shared, $this->payload([$me, $anna]));

        $this->actingAs($anna)
            ->patchJson($this->entryUrl($shared, $entry), ['description' => 'x'])
            ->assertForbidden();
        $this->actingAs($anna)->deleteJson($this->entryUrl($shared, $entry))->assertForbidden();
    }

    public function test_edit_and_delete_change_the_balance(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 5_000);
        $entry = $this->book($me, $shared, $this->payload([$me, $anna]));
        $this->assertBalance($me, $shared, 4_000);

        $this->actingAs($me)->patchJson($this->entryUrl($shared, $entry), [
            'amount_cents' => 3_000,
            'split' => $this->split([$me, $anna]),
        ])->assertOk();
        $this->assertBalance($me, $shared, 2_000);

        $this->actingAs($me)->deleteJson($this->entryUrl($shared, $entry))->assertNoContent();
        $this->assertBalance($me, $shared, 5_000);
    }

    public function test_entries_of_an_inactive_pot_are_read_only(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $entry = $this->book($me, $shared, $this->payload([$me, $anna]));
        SharedPot::query()->where('shared_account_id', $shared->id)->update(['deactivated_at' => now()]);

        $this->actingAs($me)
            ->patchJson($this->entryUrl($shared, $entry), ['description' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);
        $this->actingAs($me)
            ->deleteJson($this->entryUrl($shared, $entry))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);

        self::assertSame(1, SharedTransaction::query()->count());
        $this->actingAs($me)->getJson($this->entriesUrl($shared))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_moving_an_entry_to_an_inactive_pot_is_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair(withPot: false);
        $entry = $this->book($me, $shared, $this->payload([$me, $anna], ['paid_from_pot' => false, 'paid_by' => $me->id]));

        $this->actingAs($me)
            ->patchJson($this->entryUrl($shared, $entry), ['paid_from_pot' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);

        self::assertFalse($entry->refresh()->paid_from_pot);
    }

    public function test_entries_with_a_member_payer_stay_editable_without_a_pot(): void
    {
        [$me, $anna, $shared] = $this->pair(withPot: false);
        $entry = $this->book($me, $shared, $this->payload([$me, $anna], ['paid_from_pot' => false, 'paid_by' => $me->id]));

        $this->actingAs($me)->patchJson($this->entryUrl($shared, $entry), ['description' => 'x'])->assertOk();
        $this->actingAs($me)->deleteJson($this->entryUrl($shared, $entry))->assertNoContent();
    }

    public function test_a_pot_entry_notifies_the_other_participants_only(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $outsider = User::factory()->createOne();
        Account::factory()->main()->for($outsider)->createOne();
        $shared->members()->attach($outsider->id, ['joined_at' => now()]);
        Notification::fake();

        $this->actingAs($me)->postJson($this->entriesUrl($shared), $this->payload([$me, $anna]))->assertCreated();

        Notification::assertSentTo($anna, SharedTransactionAdded::class);
        Notification::assertNotSentTo($me, SharedTransactionAdded::class);
        Notification::assertNotSentTo($outsider, SharedTransactionAdded::class);
        Notification::assertNothingSentTo($outsider);
        Notification::assertNotSentTo($anna, SharedTransactionOpened::class);
    }

    public function test_the_spec_example_holds(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 200_000);

        $this->actingAs($me)->postJson($this->entriesUrl($shared), $this->payload([$me, $anna], ['amount_cents' => 120_000]))->assertCreated();
        $this->actingAs($me)->postJson($this->entriesUrl($shared), $this->payload([$me, $anna], [
            'paid_from_pot' => false,
            'paid_by' => $me->id,
            'amount_cents' => 10_000,
        ]))->assertCreated();

        $this->assertBalance($anna, $shared, 80_000);
        $this->actingAs($anna)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertJsonFragment(['user_id' => $me->id, 'net_cents' => 5_000])
            ->assertJsonFragment(['user_id' => $anna->id, 'net_cents' => -5_000]);
    }

    private function assertBalance(User $viewer, SharedAccount $shared, int $cents): void
    {
        $this->actingAs($viewer)
            ->getJson("/api/v1/shared-accounts/{$shared->id}/pot")
            ->assertOk()
            ->assertJsonPath('data.balance_cents', $cents);
    }

    private function assertNoDebt(User $viewer, SharedAccount $shared): void
    {
        $this->actingAs($viewer)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertJsonPath('data.members.0.net_cents', 0)
            ->assertJsonPath('data.members.1.net_cents', 0);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function book(User $creator, SharedAccount $shared, array $payload): SharedTransaction
    {
        $id = $this->actingAs($creator)
            ->postJson($this->entriesUrl($shared), $payload)
            ->assertCreated()
            ->json('data.id');

        return SharedTransaction::query()->whereKey($id)->firstOrFail();
    }

    /**
     * @param list<User> $participants
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(array $participants, array $overrides = []): array
    {
        return array_filter([
            'type' => 'expense',
            'amount_cents' => 1_000,
            'booked_on' => '2026-05-05',
            'category_id' => Category::factory()->createOne()->id,
            'paid_from_pot' => true,
            'split' => $this->split($participants),
            ...$overrides,
        ], static fn(mixed $value): bool => $value !== false);
    }

    /**
     * @param list<User> $participants
     *
     * @return array{mode: string, participants: list<array{user_id: int}>}
     */
    private function split(array $participants): array
    {
        return [
            'mode' => 'equal',
            'participants' => array_map(static fn(User $user): array => ['user_id' => $user->id], $participants),
        ];
    }

    private function entriesUrl(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/transactions";
    }

    private function entryUrl(SharedAccount $shared, SharedTransaction $entry): string
    {
        return $this->entriesUrl($shared) . "/{$entry->id}";
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(int $openingCents = 0, bool $withPot = true): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        if ($withPot) {
            $shared->pot()->create(['opening_balance_cents' => $openingCents]);
        }

        return [$me, $anna, $shared];
    }
}
