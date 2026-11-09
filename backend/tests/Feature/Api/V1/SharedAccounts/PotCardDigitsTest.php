<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ReplacePotCardDigitsAction;
use App\Http\Controllers\Api\V1\SharedAccounts\ReplacePotCardDigitsController;
use App\Http\Requests\Api\V1\SharedAccounts\ReplacePotCardDigitsRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedPotResource;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedPot;
use App\Models\SharedPotCardDigit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GEM-22: the pot keeps the card endings of the real shared bank card. Every member sees and changes them.
 */
#[CoversClass(ReplacePotCardDigitsAction::class)]
#[CoversClass(ReplacePotCardDigitsController::class)]
#[CoversClass(ReplacePotCardDigitsRequest::class)]
#[CoversClass(SharedPotResource::class)]
#[CoversClass(SharedPot::class)]
#[CoversClass(SharedPotCardDigit::class)]
final class PotCardDigitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_non_members_are_rejected(): void
    {
        [, , $shared] = $this->pair();
        $stranger = User::factory()->createOne();

        $this->putJson($this->url($shared), ['card_digits' => ['1234']])->assertUnauthorized();
        $this->actingAs($stranger)->putJson($this->url($shared), ['card_digits' => ['1234']])->assertForbidden();
    }

    public function test_a_member_replaces_the_list_and_gets_it_sorted_with_leading_zeros(): void
    {
        [$me, , $shared] = $this->pair();
        $this->actingAs($me)->putJson($this->url($shared), ['card_digits' => ['9999']])->assertOk();

        $this->actingAs($me)->putJson($this->url($shared), ['card_digits' => ['1234', '0042']])
            ->assertOk()
            ->assertJsonPath('data.card_digits', ['0042', '1234'])
            ->assertJsonPath('data.active', true);
    }

    public function test_every_member_reads_and_changes_the_digits(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->actingAs($me)->putJson($this->url($shared), ['card_digits' => ['1234']])->assertOk();

        $this->actingAs($anna)->getJson($this->potUrl($shared))->assertJsonPath('data.card_digits', ['1234']);
        $this->actingAs($anna)->putJson($this->url($shared), ['card_digits' => ['5678']])->assertOk();
        $this->actingAs($me)->getJson($this->potUrl($shared))->assertJsonPath('data.card_digits', ['5678']);
    }

    public function test_an_empty_list_clears_them(): void
    {
        [$me, , $shared] = $this->pair();
        $this->actingAs($me)->putJson($this->url($shared), ['card_digits' => ['1234']])->assertOk();

        $this->actingAs($me)->putJson($this->url($shared), ['card_digits' => []])
            ->assertOk()
            ->assertJsonPath('data.card_digits', []);
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidBodies')]
    public function test_invalid_lists_are_rejected(array $body): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->putJson($this->url($shared), $body)->assertUnprocessable();

        self::assertSame(0, SharedPotCardDigit::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidBodies(): array
    {
        return [
            'missing' => [[]],
            'too short' => [['card_digits' => ['123']]],
            'too long' => [['card_digits' => ['12345']]],
            'letter' => [['card_digits' => ['12a4']]],
            'integer' => [['card_digits' => [1234]]],
            'duplicate' => [['card_digits' => ['1234', '1234']]],
            'more than ten' => [['card_digits' => ['0000', '0001', '0002', '0003', '0004', '0005', '0006', '0007', '0008', '0009', '0010']]],
        ];
    }

    public function test_it_needs_an_active_pot(): void
    {
        [$me, , $shared] = $this->pair(withPot: false);

        $this->actingAs($me)->putJson($this->url($shared), ['card_digits' => ['1234']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);
    }

    public function test_the_digits_stay_when_the_pot_is_switched_off_and_on(): void
    {
        [$me, , $shared] = $this->pair();
        $this->actingAs($me)->putJson($this->url($shared), ['card_digits' => ['1234']])->assertOk();

        $this->actingAs($me)->deleteJson($this->potUrl($shared))->assertNoContent();
        $this->actingAs($me)->getJson($this->potUrl($shared))->assertJsonPath('data.card_digits', []);
        $this->actingAs($me)->postJson($this->potUrl($shared))
            ->assertCreated()
            ->assertJsonPath('data.card_digits', ['1234']);
    }

    public function test_the_same_digits_may_stand_on_the_pot_and_on_a_private_account(): void
    {
        [$me, , $shared] = $this->pair();
        $main = Account::query()->where('user_id', $me->id)->firstOrFail();
        $this->actingAs($me)->putJson("/api/v1/accounts/{$main->id}/card-digits", ['card_digits' => ['1234']])->assertOk();

        $this->actingAs($me)->putJson($this->url($shared), ['card_digits' => ['1234']])->assertOk();
    }

    public function test_private_digits_stay_out_of_the_pot_response(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $main = Account::query()->where('user_id', $me->id)->firstOrFail();
        $this->actingAs($me)->putJson("/api/v1/accounts/{$main->id}/card-digits", ['card_digits' => ['7777']])->assertOk();
        $this->actingAs($me)->putJson($this->url($shared), ['card_digits' => ['1234']])->assertOk();

        $response = $this->actingAs($anna)->getJson($this->potUrl($shared))->assertOk();

        self::assertStringNotContainsString('7777', (string) $response->getContent());
    }

    private function url(SharedAccount $shared): string
    {
        return $this->potUrl($shared) . '/card-digits';
    }

    private function potUrl(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/pot";
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(bool $withPot = true): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        if ($withPot) {
            $shared->pot()->create(['opening_balance_cents' => 0]);
        }

        return [$me, $anna, $shared];
    }
}
