<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Actions\SharedAccounts\NotifySharedTransactionAdded;
use App\Actions\SharedAccounts\PersistSharedTransaction;
use App\Models\Account;
use App\Models\Category;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use App\Notifications\SharedTransactionAdded;
use App\Notifications\SharedTransactionNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[CoversClass(NotifySharedTransactionAdded::class)]
#[CoversClass(PersistSharedTransaction::class)]
#[CoversClass(CreateSharedTransactionAction::class)]
#[CoversClass(SharedTransactionAdded::class)]
#[CoversClass(SharedTransactionNotice::class)]
final class NotifySharedTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_participant_except_the_creator_is_notified(): void
    {
        Notification::fake();
        [$me, $anna, $ben, $shared] = $this->trio();

        $this->book($me, $shared, $me, [$me, $anna, $ben])->assertCreated();

        $transaction = SharedTransaction::query()->firstOrFail();

        foreach ([$anna, $ben] as $member) {
            Notification::assertSentTo(
                $member,
                SharedTransactionAdded::class,
                static fn(SharedTransactionAdded $n): bool => $n->type() === 'transaction_added'
                    && $n->toArray($member) === [
                        'shared_account_id' => $shared->id,
                        'shared_transaction_id' => $transaction->id,
                        'name' => $shared->name,
                        'by' => $me->username,
                        'amount_cents' => 900,
                    ],
            );
        }
        Notification::assertNotSentTo($me, SharedTransactionAdded::class);
        Notification::assertCount(2);
    }

    public function test_non_participant_member_is_not_notified(): void
    {
        Notification::fake();
        [$me, $anna, $ben, $shared] = $this->trio();

        $this->book($me, $shared, $me, [$me, $anna])->assertCreated();

        Notification::assertSentTo($anna, SharedTransactionAdded::class);
        Notification::assertNotSentTo($ben, SharedTransactionAdded::class);
        Notification::assertCount(1);
    }

    public function test_payer_who_is_not_a_participant_is_notified(): void
    {
        Notification::fake();
        [$me, $anna, $ben, $shared] = $this->trio();

        $this->book($me, $shared, $ben, [$me, $anna])->assertCreated();

        Notification::assertSentTo($ben, SharedTransactionAdded::class);
        Notification::assertSentTo($anna, SharedTransactionAdded::class);
        Notification::assertCount(2);
    }

    public function test_invalid_transaction_sends_nothing(): void
    {
        Notification::fake();
        [$me, $anna, , $shared] = $this->trio();

        $this->book($me, $shared, $me, [$me, $anna], 0)->assertUnprocessable();

        Notification::assertNothingSent();
    }

    /**
     * @return array{User, User, User, SharedAccount}
     */
    private function trio(): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $ben = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna, $ben] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$me, $anna, $ben, $shared];
    }

    /**
     * @param list<User> $participants
     *
     * @return TestResponse<Response>
     */
    private function book(User $actor, SharedAccount $shared, User $payer, array $participants, int $cents = 900): TestResponse
    {
        return $this->actingAs($actor)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => $cents,
            'booked_on' => '2026-05-04',
            'description' => 'Rent',
            'category_id' => Category::factory()->createOne()->id,
            'paid_by' => $payer->id,
            'split' => [
                'mode' => 'equal',
                'participants' => array_map(static fn(User $u): array => ['user_id' => $u->id], $participants),
            ],
        ]);
    }
}
