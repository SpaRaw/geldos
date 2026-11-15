<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ReplaceSharedAccountCardsAction;
use App\Domain\Identity\Locale;
use App\Models\SharedAccount;
use App\Models\SharedAccountCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GEM-24: group cards with one holder each, kept in the group settings.
 */
#[CoversClass(ReplaceSharedAccountCardsAction::class)]
final class GroupCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_replace_sets_the_cards_and_returns_the_account(): void
    {
        [$me, $anna, $shared] = $this->pair(on: true);

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => [
            ['digits' => '0042', 'holder_id' => $me->id],
            ['digits' => '1234', 'holder_id' => $anna->id],
        ]])
            ->assertOk()
            ->assertJsonCount(2, 'data.cards')
            ->assertJsonPath('data.cards.0.digits', '0042')
            ->assertJsonPath('data.cards.0.holder.id', $me->id)
            ->assertJsonPath('data.cards.0.holder.name', $me->username)
            ->assertJsonPath('data.cards.1.digits', '1234')
            ->assertJsonPath('data.cards.1.holder.id', $anna->id);

        self::assertSame(['0042', '1234'], SharedAccountCard::query()->orderBy('digits')->pluck('digits')->all());
    }

    public function test_unchanged_digits_keep_their_id_and_missing_ones_go(): void
    {
        [$me, $anna, $shared] = $this->pair(on: true);
        $keep = $this->card($shared, '1111', $me);
        $drop = $this->card($shared, '2222', $me);

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => [
            ['digits' => '1111', 'holder_id' => $anna->id],
            ['digits' => '3333', 'holder_id' => $me->id],
        ]])->assertOk();

        self::assertSame($anna->id, $keep->refresh()->holder_id);
        self::assertNull(SharedAccountCard::query()->find($drop->id));
        self::assertSame(['1111', '3333'], SharedAccountCard::query()->orderBy('digits')->pluck('digits')->all());
        self::assertSame($keep->id, SharedAccountCard::query()->where('digits', '1111')->value('id'));
    }

    public function test_an_empty_list_removes_all_cards(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $this->card($shared, '1111', $me);

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => []])
            ->assertOk()
            ->assertJsonPath('data.cards', []);
        $this->assertDatabaseCount('shared_account_cards', 0);
    }

    public function test_another_group_may_use_the_same_digits(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $other = SharedAccount::factory()->withBankAccount()->createOne();
        $other->members()->attach($me->id, ['joined_at' => now()]);
        $this->card($other, '1111', $me);

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => [['digits' => '1111', 'holder_id' => $me->id]]])
            ->assertOk();
        $this->assertDatabaseCount('shared_account_cards', 2);
    }

    public function test_a_holder_who_is_not_a_member_is_rejected(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $stranger = User::factory()->createOne();

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => [['digits' => '1111', 'holder_id' => $stranger->id]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cards.0.holder_id']);
        $this->assertDatabaseCount('shared_account_cards', 0);
    }

    public function test_a_holder_of_another_group_is_rejected_even_if_member_there(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $other = SharedAccount::factory()->createOne();
        $mate = User::factory()->createOne();
        $other->members()->attach($mate->id, ['joined_at' => now()]);

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => [['digits' => '1111', 'holder_id' => $mate->id]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cards.0.holder_id']);
    }

    public function test_duplicate_digits_are_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair(on: true);

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => [
            ['digits' => '1111', 'holder_id' => $me->id],
            ['digits' => '1111', 'holder_id' => $anna->id],
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cards.0.digits', 'cards.1.digits']);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function badDigits(): array
    {
        return [
            'three digits' => ['123'],
            'five digits' => ['12345'],
            'letters' => ['12a4'],
            'int' => [1234],
            'null' => [null],
        ];
    }

    #[DataProvider('badDigits')]
    public function test_digits_must_be_exactly_four_ascii_digits(mixed $digits): void
    {
        [$me, , $shared] = $this->pair(on: true);

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => [['digits' => $digits, 'holder_id' => $me->id]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cards.0.digits']);
    }

    public function test_at_most_ten_cards(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $cards = array_map(static fn(int $i): array => ['digits' => sprintf('%04d', $i), 'holder_id' => $me->id], range(1, 11));

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => $cards])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cards']);

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => array_slice($cards, 0, 10)])->assertOk();
    }

    public function test_the_cards_key_is_required_and_a_list(): void
    {
        [$me, , $shared] = $this->pair(on: true);

        $this->actingAs($me)->putJson($this->url($shared), [])->assertUnprocessable()->assertJsonValidationErrors(['cards']);
        $this->actingAs($me)->putJson($this->url($shared), ['cards' => ['a' => ['digits' => '1111', 'holder_id' => $me->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['cards']);
    }

    public function test_holder_id_must_be_an_integer(): void
    {
        [$me, , $shared] = $this->pair(on: true);

        $this->actingAs($me)->putJson($this->url($shared), ['cards' => [['digits' => '1111', 'holder_id' => 'x']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['cards.0.holder_id']);
        $this->actingAs($me)->putJson($this->url($shared), ['cards' => [['digits' => '1111']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['cards.0.holder_id']);
    }

    public function test_with_the_bank_account_off_it_is_422_in_both_languages(): void
    {
        [$me, , $shared] = $this->pair(on: false);
        $payload = ['cards' => [['digits' => '1111', 'holder_id' => $me->id]]];

        $me->locale = Locale::En;
        $me->save();
        $this->actingAs($me)->putJson($this->url($shared), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['has_bank_account' => 'Contributions and payouts need the shared bank account. Switch it on in the group settings.']);

        $me->locale = Locale::De;
        $me->save();
        $this->actingAs($me)->putJson($this->url($shared), $payload)
            ->assertJsonValidationErrors(['has_bank_account' => 'Einzahlungen und Auszahlungen brauchen das gemeinsame Bankkonto. Schalte es in den Gruppeneinstellungen ein.']);
        $this->assertDatabaseCount('shared_account_cards', 0);
    }

    public function test_cards_stay_stored_but_hidden_while_the_switch_is_off(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $this->card($shared, '1111', $me);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => false])
            ->assertOk()
            ->assertJsonPath('data.cards', []);
        $this->getJson("/api/v1/shared-accounts/{$shared->id}")->assertJsonPath('data.cards', []);
        $this->assertDatabaseCount('shared_account_cards', 1);

        $this->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => true])
            ->assertOk()
            ->assertJsonPath('data.cards.0.digits', '1111');
    }

    public function test_show_and_list_include_the_cards(): void
    {
        [$me, $anna, $shared] = $this->pair(on: true);
        $this->card($shared, '1111', $anna);
        $this->card($shared, '0009', $me);
        $shared->update(['name' => 'Zed']);
        $off = SharedAccount::factory()->createOne(['name' => 'Off']);
        $off->members()->attach($me->id, ['joined_at' => now()]);
        $this->card($off, '5555', $me);

        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}")
            ->assertOk()
            ->assertJsonPath('data.cards.0.digits', '0009')
            ->assertJsonPath('data.cards.1.digits', '1111')
            ->assertJsonPath('data.cards.1.holder', ['id' => $anna->id, 'name' => $anna->username])
            ->assertJsonPath('data.cards.1.id', SharedAccountCard::query()->where('digits', '1111')->value('id'));

        $this->getJson('/api/v1/shared-accounts')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Off')
            ->assertJsonPath('data.0.cards', [])
            ->assertJsonCount(2, 'data.1.cards');
    }

    public function test_a_non_member_gets_403_and_changes_nothing(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $stranger = User::factory()->createOne();

        $this->actingAs($stranger)->putJson($this->url($shared), ['cards' => [['digits' => '1111', 'holder_id' => $me->id]]])
            ->assertForbidden();
        $this->assertDatabaseCount('shared_account_cards', 0);
    }

    public function test_guests_get_401_and_unknown_accounts_404(): void
    {
        [$me, , $shared] = $this->pair(on: true);

        $this->putJson($this->url($shared), ['cards' => []])->assertUnauthorized();
        $this->actingAs($me)->putJson('/api/v1/shared-accounts/999999/cards', ['cards' => []])->assertNotFound();
    }

    public function test_the_route_is_rate_limited(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $this->actingAs($me);

        for ($i = 0; $i < 30; $i++) {
            $this->putJson($this->url($shared), ['cards' => []])->assertOk();
        }
        $this->putJson($this->url($shared), ['cards' => []])->assertStatus(429);
    }

    private function url(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/cards";
    }

    private function card(SharedAccount $shared, string $digits, User $holder): SharedAccountCard
    {
        $card = new SharedAccountCard(['digits' => $digits]);
        $card->shared_account_id = $shared->id;
        $card->holder_id = $holder->id;
        $card->save();

        return $card;
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(bool $on): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne(['has_bank_account' => $on]);

        foreach ([$me, $anna] as $member) {
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$me, $anna, $shared];
    }
}
