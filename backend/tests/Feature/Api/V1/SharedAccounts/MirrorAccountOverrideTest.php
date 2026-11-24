<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateOpenSharedTransactionAction;
use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Actions\SharedAccounts\CreateSharedTransactionOnAccountAction;
use App\Actions\SharedAccounts\MirrorSharedTransactionAction;
use App\Actions\SharedAccounts\PersistSharedTransaction;
use App\Http\Controllers\Api\V1\SharedAccounts\CreateSharedTransactionController;
use App\Http\Requests\Api\V1\SharedAccounts\CreateSharedTransactionRequest;
use App\Models\Account;
use App\Models\Category;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * OCR-07, VER-05: a scanned own card books the mirror of this expense on that card's account, not the target account.
 */
#[CoversClass(CreateOpenSharedTransactionAction::class)]
#[CoversClass(CreateSharedTransactionOnAccountAction::class)]
#[CoversClass(PersistSharedTransaction::class)]
#[CoversClass(CreateSharedTransactionAction::class)]
#[CoversClass(MirrorSharedTransactionAction::class)]
#[CoversClass(CreateSharedTransactionController::class)]
#[CoversClass(CreateSharedTransactionRequest::class)]
final class MirrorAccountOverrideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_non_members_are_rejected(): void
    {
        [$me, , $shared] = $this->pair();
        $stranger = User::factory()->createOne();
        $body = $this->body($me, $shared, ['mirror_account_id' => $this->main($me)->id]);

        $this->postJson($this->url($shared), $body)->assertUnauthorized();
        $this->actingAs($stranger)->postJson($this->url($shared), $body)->assertForbidden();
    }

    public function test_the_mirror_lands_on_the_scanned_account(): void
    {
        [$me, , $shared] = $this->pair();
        $card = Account::factory()->for($me)->createOne();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['mirror_account_id' => $card->id]))
            ->assertCreated();

        self::assertSame($card->id, Transaction::query()->sole()->account_id);
    }

    public function test_without_it_the_target_account_is_used(): void
    {
        [$me, , $shared] = $this->pair();
        Account::factory()->for($me)->createOne();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared))->assertCreated();

        self::assertSame($this->main($me)->id, Transaction::query()->sole()->account_id);
    }

    public function test_a_later_edit_keeps_the_mirror_on_that_account(): void
    {
        [$me, , $shared] = $this->pair();
        $card = Account::factory()->for($me)->createOne();
        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['mirror_account_id' => $card->id]))
            ->assertCreated();
        $entry = SharedTransaction::query()->sole();

        $this->actingAs($me)->patchJson("{$this->url($shared)}/{$entry->id}", ['description' => 'Neu'])->assertOk();

        self::assertSame($card->id, Transaction::query()->sole()->account_id);
    }

    public function test_foreign_and_archived_accounts_are_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $archived = Account::factory()->for($me)->createOne(['archived_at' => now()]);

        foreach ([$this->main($anna)->id, $archived->id, 999_999] as $accountId) {
            $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['mirror_account_id' => $accountId]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['mirror_account_id']);
        }

        self::assertSame(0, SharedTransaction::query()->count());
    }

    /**
     * @param array<string, mixed> $payer
     */
    #[DataProvider('otherPayers')]
    public function test_it_needs_me_as_payer(array $payer): void
    {
        [$me, $anna, $shared] = $this->pair();
        $shared->update(['has_bank_account' => true]);
        $payer = array_map(static fn(mixed $value): mixed => $value === 'anna' ? $anna->id : $value, $payer);

        $this->actingAs($me)->postJson($this->url($shared), [
            ...$this->body($me, $shared, ['mirror_account_id' => $this->main($me)->id]),
            ...$payer,
        ])->assertUnprocessable()->assertJsonValidationErrors(['mirror_account_id']);

        self::assertSame(0, SharedTransaction::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function otherPayers(): array
    {
        return [
            'another member' => [['paid_by' => 'anna']],
            'an open payer' => [['paid_by' => null]],
        ];
    }

    public function test_it_must_be_an_integer(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->body($me, $shared, ['mirror_account_id' => '1']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mirror_account_id']);
    }

    private function main(User $user): Account
    {
        return Account::query()->where('user_id', $user->id)->where('is_main', true)->firstOrFail();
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

    private function url(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/transactions";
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
