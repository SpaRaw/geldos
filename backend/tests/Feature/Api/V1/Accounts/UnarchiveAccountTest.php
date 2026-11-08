<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Accounts;

use App\Actions\Accounts\UnarchiveAccountAction;
use App\Domain\Identity\Locale;
use App\Http\Controllers\Api\V1\Accounts\UnarchiveAccountController;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\Account;
use App\Models\User;
use App\Policies\AccountPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(UnarchiveAccountController::class)]
#[CoversClass(UnarchiveAccountAction::class)]
#[CoversClass(AccountResource::class)]
#[CoversClass(AccountPolicy::class)]
final class UnarchiveAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $account = Account::factory()->archived()->createOne();

        $this->postJson("/api/v1/accounts/{$account->id}/unarchive")->assertUnauthorized();

        self::assertNotNull($account->refresh()->archived_at);
    }

    public function test_owner_unarchives_the_account(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->archived()->createOne(['opening_balance_cents' => 250]);

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/unarchive")
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $account->id,
                'name' => $account->name,
                'type' => 'private',
                'is_main' => false,
                'opening_balance_cents' => 250,
                'balance_cents' => 250,
                'archived_at' => null,
                'card_digits' => [],
            ]]);

        self::assertNull($account->refresh()->archived_at);
    }

    public function test_unarchiving_an_active_account_changes_nothing(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/unarchive")
            ->assertOk()
            ->assertJsonPath('data.archived_at', null);
    }

    public function test_foreign_accounts_are_forbidden(): void
    {
        $account = Account::factory()->archived()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->postJson("/api/v1/accounts/{$account->id}/unarchive")
            ->assertForbidden();

        self::assertNotNull($account->refresh()->archived_at);
    }

    public function test_unknown_accounts_are_not_found_without_leaking_model_details(): void
    {
        config(['app.debug' => false]);

        $this->actingAs(User::factory()->createOne(['locale' => Locale::En]))
            ->postJson('/api/v1/accounts/999999/unarchive')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not found.']);
    }
}
