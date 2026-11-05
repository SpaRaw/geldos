<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Friendship;

use App\Actions\Friendship\GenerateFriendQrAction;
use App\Actions\Friendship\RedeemFriendQrAction;
use App\Domain\Friendship\Exceptions\InvalidFriendQrCode;
use App\Domain\Friendship\FriendQrCode;
use App\Domain\Friendship\FriendQrSigner;
use App\Domain\Friendship\FriendshipStatus;
use App\Domain\Friendship\FriendToken;
use App\Http\Controllers\Api\V1\Friendship\RedeemFriendQrController;
use App\Http\Controllers\Api\V1\Friendship\ShowFriendQrController;
use App\Http\Requests\Api\V1\Friendship\RedeemFriendQrRequest;
use App\Http\Resources\Api\V1\Friendship\FriendQrResource;
use App\Models\Friendship;
use App\Models\User;
use App\Notifications\FriendRequestReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[CoversClass(ShowFriendQrController::class)]
#[CoversClass(RedeemFriendQrController::class)]
#[CoversClass(GenerateFriendQrAction::class)]
#[CoversClass(RedeemFriendQrAction::class)]
#[CoversClass(RedeemFriendQrRequest::class)]
#[CoversClass(FriendQrResource::class)]
#[CoversClass(FriendQrCode::class)]
#[CoversClass(InvalidFriendQrCode::class)]
final class FriendQrTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/friend-link/qr')->assertUnauthorized();
        $this->postJson('/api/v1/friendships/qr', [])->assertUnauthorized();
    }

    public function test_the_qr_has_the_friend_link_with_expiry_and_code(): void
    {
        Date::setTestNow('2026-10-26 12:00:00');
        config()->set(['app.url' => 'https://api.geldos.example', 'app.frontend_url' => 'https://geldos.example']);
        $owner = User::factory()->createOne();

        $response = $this->actingAs($owner)->getJson('/api/v1/friend-link/qr')->assertOk();

        $expiry = Date::now()->getTimestamp() + 300;
        $token = $this->tokenOf($owner);
        $code = $this->signer()->sign($owner->id, new FriendToken($token), $expiry);
        $response->assertExactJson([
            'url' => 'https://geldos.example/f/' . $token . '?e=' . $expiry . '&c=' . $code,
            'expires_at' => Date::createFromTimestamp($expiry)->toIso8601String(),
        ]);
    }

    public function test_scanning_opens_a_pending_request_and_notifies_the_owner(): void
    {
        Notification::fake();
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $payload = $this->payloadFor($owner);

        $response = $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)->assertCreated();

        $friendship = Friendship::query()->sole();
        $response->assertExactJson(['data' => [
            'id' => $friendship->id,
            'status' => 'pending',
            'user' => ['id' => $owner->id, 'username' => $owner->username],
        ]]);
        self::assertSame(FriendshipStatus::Pending, $friendship->status);
        self::assertNull($friendship->accepted_at);
        self::assertSame($scanner->id, $friendship->requester_id);
        Notification::assertSentTo($owner, FriendRequestReceived::class);
        $this->actingAs($owner)->getJson('/api/v1/friends')->assertOk()->assertJsonMissing(['id' => $scanner->id]);
    }

    public function test_the_owner_confirms_a_scan(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $friendship = $this->scan($scanner, $owner);

        $this->actingAs($owner)->postJson('/api/v1/friend-requests/' . $friendship->id . '/accept')->assertOk();

        self::assertSame(FriendshipStatus::Accepted, $friendship->refresh()->status);
        $this->actingAs($owner)->getJson('/api/v1/friends')->assertOk()->assertJsonFragment(['id' => $scanner->id]);
    }

    public function test_the_owner_declines_a_scan(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $friendship = $this->scan($scanner, $owner);

        $this->actingAs($owner)->postJson('/api/v1/friend-requests/' . $friendship->id . '/decline')->assertNoContent();

        self::assertSame(0, Friendship::query()->count());
    }

    public function test_the_scanner_cannot_confirm_their_own_scan(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $friendship = $this->scan($scanner, $owner);

        $this->actingAs($scanner)->postJson('/api/v1/friend-requests/' . $friendship->id . '/accept')->assertForbidden();

        self::assertSame(FriendshipStatus::Pending, $friendship->refresh()->status);
    }

    public function test_a_foreign_user_cannot_confirm_or_decline_a_scan(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $stranger = User::factory()->createOne();
        $friendship = $this->scan($scanner, $owner);

        $this->actingAs($stranger)->postJson('/api/v1/friend-requests/' . $friendship->id . '/accept')->assertForbidden();
        $this->actingAs($stranger)->postJson('/api/v1/friend-requests/' . $friendship->id . '/decline')->assertForbidden();

        self::assertSame(FriendshipStatus::Pending, $friendship->refresh()->status);
    }

    public function test_an_unanswered_scan_stays_pending_and_is_no_friendship(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $friendship = $this->scan($scanner, $owner);

        $this->travel(2)->days();

        self::assertSame(FriendshipStatus::Pending, $friendship->refresh()->status);
        $this->actingAs($scanner)->getJson('/api/v1/friends')->assertOk()->assertJsonMissing(['id' => $owner->id]);
    }

    public function test_an_open_request_between_the_two_is_not_accepted_by_scanning(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $payload = $this->payloadFor($owner);
        Friendship::factory()->between($owner, $scanner)->requestedBy($owner)->create();

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);

        self::assertSame(FriendshipStatus::Pending, Friendship::query()->sole()->status);
    }

    public function test_scanning_twice_is_422(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $payload = $this->payloadFor($owner);

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)->assertCreated();
        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)->assertUnprocessable();

        self::assertSame(1, Friendship::query()->count());
    }

    public function test_an_expired_code_is_422(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $payload = $this->payloadFor($owner);

        $this->travel(301)->seconds();

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['c']);
        self::assertSame(0, Friendship::query()->count());
    }

    public function test_a_code_is_valid_until_the_last_second(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $payload = $this->payloadFor($owner);

        $this->travel(300)->seconds();

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)->assertCreated();
    }

    public function test_a_tampered_code_is_422(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $payload = $this->payloadFor($owner);
        $payload['c'] = str_repeat('0', 64);

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['c']);
    }

    public function test_a_prolonged_expiry_is_422(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $payload = $this->payloadFor($owner);
        $payload['e'] += 3600;

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['c']);
    }

    public function test_a_code_signed_for_another_owners_token_is_422(): void
    {
        $owner = User::factory()->createOne();
        $other = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $payload = $this->payloadFor($owner);
        $otherPayload = $this->payloadFor($other);
        $payload['c'] = $otherPayload['c'];

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)->assertUnprocessable();
    }

    public function test_regenerating_the_token_invalidates_open_codes(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        $payload = $this->payloadFor($owner);

        $this->actingAs($owner)->postJson('/api/v1/friend-link/regenerate')->assertOk();

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['c']);
        self::assertSame(0, Friendship::query()->count());
    }

    public function test_an_unknown_token_looks_like_a_bad_code(): void
    {
        $scanner = User::factory()->createOne();

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', [
            'token' => FriendToken::generate()->value,
            'e' => Date::now()->getTimestamp() + 60,
            'c' => str_repeat('a', 64),
        ])->assertUnprocessable()->assertJsonValidationErrors(['c']);
    }

    public function test_already_friends_is_422(): void
    {
        $owner = User::factory()->createOne();
        $scanner = User::factory()->createOne();
        Friendship::factory()->between($owner, $scanner)->accepted()->create();

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $this->payloadFor($owner))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public function test_the_own_code_is_422(): void
    {
        $owner = User::factory()->createOne();

        $this->actingAs($owner)->postJson('/api/v1/friendships/qr', $this->payloadFor($owner))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token']);
    }

    public function test_the_plain_link_still_needs_confirmation(): void
    {
        $token = FriendToken::generate()->value;
        User::factory()->withFriendToken($token)->createOne();
        $scanner = User::factory()->createOne();

        $this->actingAs($scanner)->postJson('/api/v1/friend-requests', ['token' => $token])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('malformedPayloads')]
    public function test_malformed_input_is_422(array $payload, string $field): void
    {
        $scanner = User::factory()->createOne();
        $valid = ['token' => FriendToken::generate()->value, 'e' => 1_900_000_000, 'c' => str_repeat('a', 64)];

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', [...$valid, ...$payload])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function malformedPayloads(): iterable
    {
        yield 'no token' => [['token' => null], 'token'];

        yield 'short token' => [['token' => 'abc'], 'token'];

        yield 'array token' => [['token' => ['x']], 'token'];

        yield 'no expiry' => [['e' => null], 'e'];

        yield 'text expiry' => [['e' => 'soon'], 'e'];

        yield 'negative expiry' => [['e' => -1], 'e'];

        yield 'float expiry' => [['e' => 1.5], 'e'];

        yield 'no code' => [['c' => null], 'c'];

        yield 'short code' => [['c' => 'abc'], 'c'];

        yield 'uppercase code' => [['c' => str_repeat('A', 64)], 'c'];

        yield 'array code' => [['c' => ['x']], 'c'];
    }

    public function test_redeeming_is_rate_limited(): void
    {
        $scanner = User::factory()->createOne();
        $payload = ['token' => FriendToken::generate()->value, 'e' => 1, 'c' => str_repeat('a', 64)];

        for ($i = 0; $i < 10; ++$i) {
            $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)->assertUnprocessable();
        }

        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)->assertTooManyRequests();
    }

    public function test_showing_the_qr_is_rate_limited(): void
    {
        $owner = User::factory()->createOne();

        for ($i = 0; $i < 30; ++$i) {
            $this->actingAs($owner)->getJson('/api/v1/friend-link/qr')->assertOk();
        }

        $this->actingAs($owner)->getJson('/api/v1/friend-link/qr')->assertTooManyRequests();
    }

    private function scan(User $scanner, User $owner): Friendship
    {
        $payload = $this->payloadFor($owner);
        $this->actingAs($scanner)->postJson('/api/v1/friendships/qr', $payload)->assertCreated();

        return Friendship::query()->sole();
    }

    /**
     * @return array{token: string, e: int, c: string}
     */
    private function payloadFor(User $owner): array
    {
        $response = $this->actingAs($owner)->getJson('/api/v1/friend-link/qr')->assertOk();
        $query = $this->queryOf($response);

        return [
            'token' => $this->tokenOf($owner),
            'e' => (int) $query['e'],
            'c' => $query['c'],
        ];
    }

    /**
     * @param TestResponse<Response> $response
     *
     * @return array{e: string, c: string}
     */
    private function queryOf(TestResponse $response): array
    {
        $url = $response->json('url');
        self::assertIsString($url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertIsString($query['e'] ?? null);
        self::assertIsString($query['c'] ?? null);

        return ['e' => $query['e'], 'c' => $query['c']];
    }

    private function tokenOf(User $owner): string
    {
        $token = $owner->refresh()->friend_token;
        self::assertIsString($token);

        return $token;
    }

    private function signer(): FriendQrSigner
    {
        return $this->app->make(FriendQrSigner::class);
    }
}
