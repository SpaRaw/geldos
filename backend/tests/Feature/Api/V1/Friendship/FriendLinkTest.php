<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Friendship;

use App\Actions\Friendship\GetFriendLinkAction;
use App\Actions\Friendship\PreviewFriendLinkAction;
use App\Actions\Friendship\RegenerateFriendLinkAction;
use App\Domain\Friendship\Exceptions\FriendLinkNotFound;
use App\Domain\Friendship\Exceptions\OwnFriendLink;
use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use App\Domain\Identity\Locale;
use App\Http\Controllers\Api\V1\Friendship\PreviewFriendLinkController;
use App\Http\Controllers\Api\V1\Friendship\RegenerateFriendLinkController;
use App\Http\Controllers\Api\V1\Friendship\ShowFriendLinkController;
use App\Http\Resources\Api\V1\Friendship\FriendLinkPreviewResource;
use App\Http\Resources\Api\V1\Friendship\FriendLinkResource;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionParameter;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[CoversClass(ShowFriendLinkController::class)]
#[CoversClass(RegenerateFriendLinkController::class)]
#[CoversClass(PreviewFriendLinkController::class)]
#[CoversClass(GetFriendLinkAction::class)]
#[CoversClass(RegenerateFriendLinkAction::class)]
#[CoversClass(PreviewFriendLinkAction::class)]
#[CoversClass(FriendLinkResource::class)]
#[CoversClass(FriendLinkPreviewResource::class)]
#[CoversClass(FriendLinkNotFound::class)]
#[CoversClass(OwnFriendLink::class)]
final class FriendLinkTest extends TestCase
{
    use RefreshDatabase;

    private const string TOKEN_PATTERN = '/\A[A-Za-z0-9_-]{43}\z/';

    public function test_guests_cannot_read_the_friend_link(): void
    {
        $this->getJson('/api/v1/friend-link')->assertUnauthorized();
    }

    public function test_guests_cannot_regenerate_the_friend_link(): void
    {
        $this->postJson('/api/v1/friend-link/regenerate')->assertUnauthorized();
    }

    public function test_guests_cannot_preview_a_friend_link(): void
    {
        $this->getJson('/api/v1/friend-link/' . FriendToken::generate()->value)->assertUnauthorized();
    }

    public function test_first_read_creates_the_token_lazily(): void
    {
        $user = User::factory()->createOne();
        self::assertNull($user->friend_token);

        $token = $this->tokenFrom($this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk());

        self::assertMatchesRegularExpression(self::TOKEN_PATTERN, $token);
        self::assertSame($token, $user->refresh()->friend_token);
    }

    public function test_the_token_is_stored_encrypted_with_a_lookup_hash(): void
    {
        $user = User::factory()->createOne();

        $token = $this->tokenFrom($this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk());

        $row = DB::table('users')->where('id', $user->id)->first(['friend_token', 'friend_token_hash']);
        self::assertNotNull($row);
        self::assertIsString($row->friend_token);
        self::assertStringNotContainsString($token, $row->friend_token);
        self::assertSame($token, Crypt::decryptString($row->friend_token));
        self::assertSame($this->app->make(FriendTokenHasher::class)->hash(new FriendToken($token)), $row->friend_token_hash);
    }

    public function test_reading_an_existing_token_starts_no_transaction(): void
    {
        $user = $this->userWithToken(FriendToken::generate()->value);
        $transactions = 0;
        Event::listen(TransactionBeginning::class, static function () use (&$transactions): void {
            ++$transactions;
        });

        $this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk();

        self::assertSame(0, $transactions);
    }

    public function test_reading_the_link_after_an_app_key_rotation_heals_the_lookup_hash(): void
    {
        $user = $this->userWithToken($token = FriendToken::generate()->value);
        $oldHash = DB::table('users')->where('id', $user->id)->value('friend_token_hash');
        $visitor = User::factory()->createOne();

        $this->rotateAppKey();

        $newHash = $this->app->make(FriendTokenHasher::class)->hash(new FriendToken($token));
        self::assertNotSame($oldHash, $newHash);
        $this->actingAs($visitor)->getJson("/api/v1/friend-link/{$token}")->assertNotFound();

        $shown = $this->tokenFrom($this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk());

        self::assertSame($token, $shown);
        self::assertSame($newHash, DB::table('users')->where('id', $user->id)->value('friend_token_hash'));
        $this->actingAs($visitor)->getJson("/api/v1/friend-link/{$token}")->assertOk();
    }

    public function test_reading_a_current_hash_writes_nothing(): void
    {
        $user = $this->userWithToken(FriendToken::generate()->value);
        $updates = 0;
        DB::listen(static function (QueryExecuted $query) use (&$updates): void {
            if (str_starts_with(mb_strtolower($query->sql), 'update')) {
                ++$updates;
            }
        });

        $this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk();
        $this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk();

        self::assertSame(0, $updates);
    }

    public function test_the_first_read_creates_the_token_inside_a_transaction(): void
    {
        $user = User::factory()->createOne();
        $transactions = 0;
        Event::listen(TransactionBeginning::class, static function () use (&$transactions): void {
            ++$transactions;
        });

        $this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk();

        self::assertSame(1, $transactions);
    }

    public function test_a_concurrent_first_read_keeps_the_token_created_by_the_other_request(): void
    {
        $user = User::factory()->createOne();
        $rival = FriendToken::generate();
        $rivalRow = [
            'friend_token' => Crypt::encryptString($rival->value),
            'friend_token_hash' => $this->app->make(FriendTokenHasher::class)->hash($rival),
        ];
        // Another request creates the token between the unlocked read and the locked re-check.
        Event::listen(TransactionBeginning::class, static function () use ($user, $rivalRow): void {
            DB::table('users')->where('id', $user->id)->update($rivalRow);
        });

        $this->actingAs($user)->getJson('/api/v1/friend-link')
            ->assertOk()
            ->assertJsonPath('token', $rival->value);

        self::assertSame($rivalRow, (array) DB::table('users')->where('id', $user->id)->first(['friend_token', 'friend_token_hash']));
    }

    public function test_token_is_stable_across_reads(): void
    {
        $user = User::factory()->createOne();

        $first = $this->tokenFrom($this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk());
        $second = $this->tokenFrom($this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk());

        self::assertSame($first, $second);
    }

    public function test_an_existing_token_is_returned_untouched(): void
    {
        $user = $this->userWithToken($token = FriendToken::generate()->value);

        $this->actingAs($user)->getJson('/api/v1/friend-link')
            ->assertOk()
            ->assertJsonPath('token', $token);
    }

    public function test_each_user_gets_a_different_token(): void
    {
        $first = $this->tokenFrom($this->actingAs(User::factory()->createOne())->getJson('/api/v1/friend-link'));
        $second = $this->tokenFrom($this->actingAs(User::factory()->createOne())->getJson('/api/v1/friend-link'));

        self::assertNotSame($first, $second);
    }

    public function test_response_is_exactly_token_and_url_built_from_the_frontend_url(): void
    {
        config()->set(['app.url' => 'https://api.geldos.example', 'app.frontend_url' => 'https://geldos.example']);
        $user = User::factory()->createOne();

        $response = $this->actingAs($user)->getJson('/api/v1/friend-link')->assertOk();

        $token = $this->tokenFrom($response);
        $response->assertExactJson(['token' => $token, 'url' => "https://geldos.example/f/{$token}"]);
    }

    public function test_url_has_no_double_slash_when_the_frontend_url_ends_with_a_slash(): void
    {
        config()->set(['app.url' => 'https://api.geldos.example', 'app.frontend_url' => 'https://geldos.example/']);
        $user = $this->userWithToken($token = FriendToken::generate()->value);

        $this->actingAs($user)->getJson('/api/v1/friend-link')
            ->assertJsonPath('url', "https://geldos.example/f/{$token}");
    }

    public function test_regenerate_returns_a_new_persisted_token(): void
    {
        config()->set(['app.url' => 'https://api.geldos.example', 'app.frontend_url' => 'https://geldos.example']);
        $user = $this->userWithToken($old = FriendToken::generate()->value);

        $response = $this->actingAs($user)->postJson('/api/v1/friend-link/regenerate')->assertOk();

        $new = $this->tokenFrom($response);
        self::assertMatchesRegularExpression(self::TOKEN_PATTERN, $new);
        self::assertNotSame($old, $new);
        self::assertSame($new, $user->refresh()->friend_token);
        $response->assertExactJson(['token' => $new, 'url' => "https://geldos.example/f/{$new}"]);
    }

    public function test_regenerate_without_an_existing_token_creates_one(): void
    {
        $user = User::factory()->createOne();

        $token = $this->tokenFrom($this->actingAs($user)->postJson('/api/v1/friend-link/regenerate')->assertOk());

        self::assertSame($token, $user->refresh()->friend_token);
    }

    public function test_read_after_regenerate_returns_the_new_token(): void
    {
        $user = $this->userWithToken(FriendToken::generate()->value);

        $new = $this->tokenFrom($this->actingAs($user)->postJson('/api/v1/friend-link/regenerate'));

        $this->actingAs($user)->getJson('/api/v1/friend-link')->assertJsonPath('token', $new);
    }

    public function test_old_token_no_longer_resolves_after_regenerate(): void
    {
        $owner = $this->userWithToken($old = FriendToken::generate()->value);
        $visitor = User::factory()->createOne();
        $this->actingAs($visitor)->getJson("/api/v1/friend-link/{$old}")->assertOk();

        $new = $this->tokenFrom($this->actingAs($owner)->postJson('/api/v1/friend-link/regenerate'));

        $this->actingAs($visitor)->getJson("/api/v1/friend-link/{$old}")->assertNotFound();
        $this->actingAs($visitor)->getJson("/api/v1/friend-link/{$new}")->assertOk();
    }

    public function test_regenerate_leaves_other_users_tokens_alone(): void
    {
        $other = $this->userWithToken($otherToken = FriendToken::generate()->value);
        $user = $this->userWithToken(FriendToken::generate()->value);

        $this->actingAs($user)->postJson('/api/v1/friend-link/regenerate')->assertOk();

        self::assertSame($otherToken, $other->refresh()->friend_token);
    }

    public function test_preview_returns_only_id_and_username_of_the_owner(): void
    {
        $owner = $this->userWithToken($token = FriendToken::generate()->value, ['username' => 'anna']);
        $visitor = User::factory()->createOne();

        $this->actingAs($visitor)->getJson("/api/v1/friend-link/{$token}")
            ->assertOk()
            ->assertExactJson(['user' => ['id' => $owner->id, 'username' => 'anna']]);
    }

    public function test_preview_of_an_unknown_token_is_not_found(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/friend-link/' . FriendToken::generate()->value)
            ->assertNotFound();
    }

    #[DataProvider('malformedTokens')]
    public function test_preview_of_a_malformed_token_is_not_found(string $token): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson("/api/v1/friend-link/{$token}")
            ->assertNotFound();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedTokens(): iterable
    {
        yield 'too short' => [str_repeat('a', 42)];

        yield 'too long' => [str_repeat('a', 44)];

        yield 'wrong alphabet' => [str_repeat('a', 42) . '.'];
    }

    public function test_preview_does_not_match_a_token_that_differs_only_in_case(): void
    {
        $this->userWithToken('A' . str_repeat('b', 42));
        $visitor = User::factory()->createOne();

        $this->actingAs($visitor)->getJson('/api/v1/friend-link/a' . str_repeat('b', 42))->assertNotFound();
        $this->actingAs($visitor)->getJson('/api/v1/friend-link/A' . str_repeat('B', 42))->assertNotFound();
    }

    public function test_preview_of_the_own_token_is_unprocessable(): void
    {
        $user = $this->userWithToken($token = FriendToken::generate()->value);

        $this->actingAs($user)->getJson("/api/v1/friend-link/{$token}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
    }

    public function test_error_messages_are_localized(): void
    {
        $user = $this->userWithToken($token = FriendToken::generate()->value);
        $user->forceFill(['locale' => Locale::De])->save();

        $this->actingAs($user)->getJson("/api/v1/friend-link/{$token}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.token.0', 'Das ist dein eigener Freundschafts-Link.');
        $this->actingAs($user)->getJson('/api/v1/friend-link/' . str_repeat('x', 43))
            ->assertNotFound()
            ->assertJsonPath('message', 'Dieser Freundschafts-Link ist ungültig oder nicht mehr aktiv.');
    }

    public function test_preview_is_rate_limited_to_30_requests_per_minute(): void
    {
        $visitor = User::factory()->createOne();
        $unknown = '/api/v1/friend-link/' . str_repeat('x', 43);

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->actingAs($visitor)->getJson($unknown)->assertNotFound();
        }

        $this->actingAs($visitor)->getJson($unknown)->assertTooManyRequests();
    }

    public function test_preview_rate_limit_does_not_block_reading_the_own_link(): void
    {
        $visitor = User::factory()->createOne();
        $unknown = '/api/v1/friend-link/' . str_repeat('x', 43);

        for ($attempt = 1; $attempt <= 31; $attempt++) {
            $this->actingAs($visitor)->getJson($unknown);
        }

        $this->actingAs($visitor)->getJson('/api/v1/friend-link')->assertOk();
    }

    public function test_preview_loads_only_the_columns_it_needs(): void
    {
        $this->userWithToken($token = FriendToken::generate()->value);
        $visitor = User::factory()->createOne();
        DB::enableQueryLog();

        $this->actingAs($visitor)->getJson("/api/v1/friend-link/{$token}")->assertOk();

        $lookups = array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            static fn(string $query): bool => preg_match('/where [`"]friend_token_hash[`"] = \?/', $query) === 1,
        ));
        self::assertCount(1, $lookups);
        self::assertMatchesRegularExpression(
            '/\Aselect [`"]id[`"], [`"]username[`"] from /',
            $lookups[0],
        );
    }

    public function test_the_preview_token_is_hidden_from_stack_traces(): void
    {
        $token = new ReflectionParameter([PreviewFriendLinkController::class, '__invoke'], 'token');

        self::assertCount(1, $token->getAttributes(SensitiveParameter::class));
    }

    public function test_unknown_tokens_are_not_reported_to_the_log(): void
    {
        $log = Log::spy();

        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/friend-link/' . FriendToken::generate()->value)
            ->assertNotFound();

        $log->shouldNotHaveReceived('error');
    }

    public function test_regenerate_is_rate_limited_to_10_requests_per_minute(): void
    {
        $user = User::factory()->createOne();

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->actingAs($user)->postJson('/api/v1/friend-link/regenerate')->assertOk();
        }

        $this->actingAs($user)->postJson('/api/v1/friend-link/regenerate')->assertTooManyRequests();
    }

    public function test_regenerate_rejects_stateful_requests_without_a_csrf_token(): void
    {
        $user = $this->userWithToken($token = FriendToken::generate()->value);
        $this->enableCsrfProtectionForSpaOrigin();

        $this->actingAs($user)->postJson('/api/v1/friend-link/regenerate')->assertStatus(419);

        self::assertSame($token, $user->refresh()->friend_token);
    }

    public function test_regenerate_accepts_stateful_requests_with_a_valid_csrf_token(): void
    {
        $user = $this->userWithToken(FriendToken::generate()->value);
        $this->enableCsrfProtectionForSpaOrigin();

        $this->withSession(['_token' => 'csrf-token'])->withHeader('X-CSRF-TOKEN', 'csrf-token')
            ->actingAs($user)->postJson('/api/v1/friend-link/regenerate')->assertOk();
    }

    /**
     * Swaps in a new app key and keeps the old one in `app.previous_keys`, as an operator would.
     */
    private function rotateAppKey(): void
    {
        $old = config()->string('app.key');
        config()->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        config()->set('app.previous_keys', [$old]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        $this->app->forgetInstance(FriendTokenHasher::class);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function userWithToken(string $token, array $attributes = []): User
    {
        return User::factory()->withFriendToken($token)->createOne($attributes);
    }

    /**
     * Laravel skips CSRF verification while the environment is "testing", and Sanctum only treats
     * requests from a configured stateful origin as session based.
     */
    private function enableCsrfProtectionForSpaOrigin(): void
    {
        app()->instance('env', 'local');
        config()->set('sanctum.stateful', ['spa.example']);
        $this->withHeader('Origin', 'https://spa.example');
    }

    /**
     * @param TestResponse<Response> $response
     */
    private function tokenFrom(TestResponse $response): string
    {
        $token = $response->json('token');
        self::assertIsString($token);

        return $token;
    }
}
