<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Accounts;

use App\Actions\Accounts\ArchiveAccountAction;
use App\Domain\Accounts\Exceptions\MainAccountCannotBeArchived;
use App\Domain\Identity\Locale;
use App\Http\Controllers\Api\V1\Accounts\ArchiveAccountController;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\Account;
use App\Models\User;
use App\Policies\AccountPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(ArchiveAccountController::class)]
#[CoversClass(ArchiveAccountAction::class)]
#[CoversClass(MainAccountCannotBeArchived::class)]
#[CoversClass(AccountResource::class)]
#[CoversClass(AccountPolicy::class)]
final class ArchiveAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $account = Account::factory()->createOne();

        $this->postJson("/api/v1/accounts/{$account->id}/archive")->assertUnauthorized();

        self::assertNull($account->refresh()->archived_at);
    }

    public function test_owner_archives_the_account(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-01 10:00:00'));
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne(['opening_balance_cents' => 500]);

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/archive")
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $account->id,
                'name' => $account->name,
                'type' => 'private',
                'is_main' => false,
                'opening_balance_cents' => 500,
                'balance_cents' => 500,
                'archived_at' => '2026-03-01T10:00:00.000000Z',
                'card_digits' => [],
            ]]);

        $archivedAt = $account->refresh()->archived_at;
        self::assertNotNull($archivedAt);
        self::assertTrue($archivedAt->equalTo(CarbonImmutable::parse('2026-03-01 10:00:00')));
    }

    public function test_archiving_twice_keeps_the_first_archive_date(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->travelTo(CarbonImmutable::parse('2026-03-01 10:00:00'));
        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/archive")->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-04-01 10:00:00'));
        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/archive")->assertOk();

        $archivedAt = $account->refresh()->archived_at;
        self::assertNotNull($archivedAt);
        self::assertTrue($archivedAt->equalTo(CarbonImmutable::parse('2026-03-01 10:00:00')));
    }

    public function test_the_main_account_cannot_be_archived(): void
    {
        $user = User::factory()->createOne(['locale' => Locale::En]);
        $main = Account::factory()->for($user)->main()->createOne();

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$main->id}/archive")
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'The main account cannot be archived.',
                'errors' => ['account' => ['The main account cannot be archived.']],
            ]);

        self::assertNull($main->refresh()->archived_at);
    }

    public function test_the_main_account_error_is_translated(): void
    {
        $user = User::factory()->createOne(['locale' => Locale::De]);
        $main = Account::factory()->for($user)->main()->createOne();

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$main->id}/archive")
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Das Hauptkonto kann nicht archiviert werden.',
                'errors' => ['account' => ['Das Hauptkonto kann nicht archiviert werden.']],
            ]);
    }

    public function test_foreign_accounts_are_forbidden(): void
    {
        $account = Account::factory()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->postJson("/api/v1/accounts/{$account->id}/archive")
            ->assertForbidden();

        self::assertNull($account->refresh()->archived_at);
    }

    public function test_foreign_main_accounts_are_forbidden_not_unprocessable(): void
    {
        $account = Account::factory()->main()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->postJson("/api/v1/accounts/{$account->id}/archive")
            ->assertForbidden();
    }

    public function test_unknown_accounts_are_not_found_without_leaking_model_details(): void
    {
        config(['app.debug' => false]);

        $this->actingAs(User::factory()->createOne(['locale' => Locale::En]))
            ->postJson('/api/v1/accounts/999999/archive')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not found.']);
    }

    public function test_the_not_found_message_is_translated(): void
    {
        config(['app.debug' => false]);

        $this->actingAs(User::factory()->createOne(['locale' => Locale::De]))
            ->postJson('/api/v1/accounts/999999/archive')
            ->assertNotFound()
            ->assertExactJson(['message' => 'Nicht gefunden.']);
    }

    public function test_guests_get_unauthorized_before_the_account_lookup(): void
    {
        $this->postJson('/api/v1/accounts/999999/archive')->assertUnauthorized();
    }

    public function test_archive_attempts_on_the_main_account_are_not_reported(): void
    {
        Exceptions::fake();
        $user = User::factory()->createOne();
        $main = Account::factory()->for($user)->main()->createOne();

        $this->actingAs($user)->postJson("/api/v1/accounts/{$main->id}/archive")->assertUnprocessable();

        Exceptions::assertNotReported(MainAccountCannotBeArchived::class);
    }

    public function test_accounts_cannot_be_deleted(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->deleteJson("/api/v1/accounts/{$account->id}")
            ->assertMethodNotAllowed();

        self::assertTrue($account->exists());
        self::assertSame(1, Account::query()->count());
    }
}
