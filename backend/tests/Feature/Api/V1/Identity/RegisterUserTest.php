<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Accounts\CreateMainAccountAction;
use App\Actions\Identity\RegisterUserAction;
use App\Domain\Identity\Locale;
use App\Http\Controllers\Api\V1\Identity\RegisterUserController;
use App\Http\Requests\Api\V1\Identity\RegisterRequest;
use App\Http\Resources\Api\V1\Identity\UserResource;
use App\Http\Rules\UniqueIgnoringCase;
use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(RegisterUserController::class)]
#[CoversClass(RegisterUserAction::class)]
#[CoversClass(CreateMainAccountAction::class)]
#[CoversClass(RegisterRequest::class)]
#[CoversClass(UniqueIgnoringCase::class)]
#[CoversClass(UserResource::class)]
#[CoversClass(User::class)]
final class RegisterUserTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/auth/register';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Sanctum only starts a session for requests coming from a stateful (SPA) origin.
        $this->withHeader('Origin', 'http://localhost');
    }

    public function test_registration_creates_the_user_and_returns_the_profile(): void
    {
        $response = $this->postJson(self::URL, self::validPayload());

        $user = User::query()->sole();
        $response->assertCreated()->assertExactJson([
            'id' => $user->id,
            'username' => 'max.mustermann',
            'email' => 'max@example.com',
            'email_verified_at' => null,
            'avatar_url' => null,
        ]);
        self::assertTrue(Hash::check('correct-horse-battery', $user->password));
    }

    public function test_registered_user_is_logged_in(): void
    {
        $this->postJson(self::URL, self::validPayload())->assertCreated();

        $this->assertAuthenticatedAs(User::query()->sole());
    }

    public function test_registration_creates_exactly_one_main_account(): void
    {
        $this->withHeader('Accept-Language', 'en');

        $this->postJson(self::URL, self::validPayload())->assertCreated();

        $account = Account::query()->sole();
        self::assertSame(User::query()->sole()->id, $account->user_id);
        self::assertTrue($account->is_main);
        self::assertSame('Main account', $account->name);
        self::assertSame(0, $account->opening_balance_cents);
    }

    public function test_main_account_name_follows_the_request_locale(): void
    {
        $this->withHeader('Accept-Language', 'de');

        $this->postJson(self::URL, self::validPayload())->assertCreated();

        self::assertSame('Hauptkonto', Account::query()->sole()->name);
    }

    public function test_failing_account_creation_rolls_back_the_user(): void
    {
        Account::creating(static function (): never {
            throw new RuntimeException('account failure');
        });
        $this->withoutExceptionHandling();

        try {
            $this->postJson(self::URL, self::validPayload());
            self::fail('Expected the account failure to surface.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('users', 0);
            $this->assertDatabaseCount('accounts', 0);
        }
    }

    public function test_the_registered_main_account_cannot_be_archived(): void
    {
        $this->postJson(self::URL, self::validPayload())->assertCreated();
        $main = Account::query()->sole();
        // Account routes need a verified email; the signed-in user's locale picks the language.
        $user = User::query()->sole();
        $user->locale = Locale::En;
        $user->markEmailAsVerified();
        $this->actingAs($user);

        $this->postJson("/api/v1/accounts/{$main->id}/archive")
            ->assertUnprocessable()
            ->assertJsonPath('errors.account.0', 'The main account cannot be archived.');

        self::assertNull($main->refresh()->archived_at);
    }

    public function test_session_is_regenerated_on_registration(): void
    {
        $sessionBeforeRegistration = Str::random(40);

        $this->withCookie(config()->string('session.cookie'), $sessionBeforeRegistration)
            ->postJson(self::URL, self::validPayload())
            ->assertCreated();

        self::assertNotSame($sessionBeforeRegistration, session()->getId());
    }

    public function test_response_never_contains_secrets(): void
    {
        $this->postJson(self::URL, self::validPayload())
            ->assertCreated()
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('remember_token');
    }

    public function test_username_keeps_its_case_and_email_is_stored_lowercase(): void
    {
        $this->postJson(self::URL, [...self::validPayload(), 'username' => 'Max_Mustermann', 'email' => 'Max.M@Example.COM'])
            ->assertCreated()
            ->assertJsonPath('username', 'Max_Mustermann')
            ->assertJsonPath('email', 'max.m@example.com');

        $this->assertDatabaseHas('users', ['username' => 'Max_Mustermann', 'email' => 'max.m@example.com']);
    }

    /**
     * @param array<string, list<string>|string|null> $overrides
     */
    #[DataProvider('invalidFields')]
    public function test_invalid_input_is_rejected(array $overrides, string $invalidField): void
    {
        $this->postJson(self::URL, [...self::validPayload(), ...$overrides])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$invalidField]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    /**
     * @return iterable<string, array{array<string, list<string>|string|null>, string}>
     */
    public static function invalidFields(): iterable
    {
        yield 'username missing' => [['username' => null], 'username'];

        yield 'username too short' => [['username' => 'ab'], 'username'];

        yield 'username too long' => [['username' => str_repeat('a', 31)], 'username'];

        yield 'username with space' => [['username' => 'max mustermann'], 'username'];

        yield 'username with at sign' => [['username' => 'max@home'], 'username'];

        yield 'username with umlaut' => [['username' => 'jürgen'], 'username'];

        yield 'username as array' => [['username' => ['max']], 'username'];

        yield 'email missing' => [['email' => null], 'email'];

        yield 'email malformed' => [['email' => 'not-an-email'], 'email'];

        yield 'email too long' => [['email' => str_repeat('a', 250) . '@example.com'], 'email'];

        yield 'email as array' => [['email' => ['max@example.com']], 'email'];

        yield 'password missing' => [['password' => null, 'password_confirmation' => null], 'password'];

        yield 'password too short' => [['password' => 'short-pw9', 'password_confirmation' => 'short-pw9'], 'password'];

        yield 'password confirmation missing' => [['password_confirmation' => null], 'password'];

        yield 'password confirmation differs' => [['password_confirmation' => 'something-else-entirely'], 'password'];
    }

    /**
     * The login rate limiter keys on the user, not on the typed string, so non-ASCII emails are fine.
     */
    #[DataProvider('nonAsciiEmails')]
    public function test_non_ascii_email_is_accepted(string $email): void
    {
        $this->postJson(self::URL, [...self::validPayload(), 'email' => $email])->assertCreated();

        $this->assertDatabaseHas('users', ['email' => mb_strtolower($email)]);
    }

    /**
     * Without the `ascii` rule, the unique rule is the only guard against a lookalike of an existing email.
     * MySQL's collation matches these to the existing row (taken); SQLite does not (a separate account).
     */
    #[DataProvider('lookalikesOfAnExistingEmail')]
    public function test_a_lookalike_of_an_existing_email_is_taken_where_the_database_matches_it(string $lookalike): void
    {
        User::factory()->createOne(['email' => 'victim@example.com']);
        $matchesExisting = User::query()->where('email', $lookalike)->exists();

        $response = $this->postJson(self::URL, [...self::validPayload(), 'email' => $lookalike]);

        $matchesExisting
            ? $response->assertUnprocessable()->assertJsonValidationErrors(['email'])
            : $response->assertCreated();
        self::assertSame(1, User::query()->where('email', $lookalike)->count());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lookalikesOfAnExistingEmail(): iterable
    {
        yield 'acute accent' => ['víctim@example.com'];

        yield 'combining grapheme joiner' => ["vi\u{034F}ctim@example.com"];

        yield 'letterlike script capital i' => ['vℐctim@example.com'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonAsciiEmails(): iterable
    {
        yield 'acute accent' => ['víctim@example.com'];

        yield 'combining grapheme joiner' => ["vi\u{034F}ctim@example.com"];

        yield 'letterlike script capital i' => ['vℐctim@example.com'];

        yield 'fullwidth letter' => ['vｉctim@example.com'];
    }

    public function test_password_with_ten_characters_is_accepted(): void
    {
        $this->postJson(self::URL, [...self::validPayload(), 'password' => 'abcdefghij', 'password_confirmation' => 'abcdefghij'])
            ->assertCreated();
    }

    public function test_username_with_boundary_lengths_and_allowed_symbols_is_accepted(): void
    {
        $this->postJson(self::URL, [...self::validPayload(), 'username' => 'a.-', 'email' => 'min@example.com'])->assertCreated();
        $this->postJson(self::URL, [...self::validPayload(), 'username' => str_repeat('_', 30), 'email' => 'max@example.com'])->assertCreated();
    }

    #[DataProvider('differentlyCasedDuplicates')]
    public function test_username_must_be_unique_ignoring_case(string $existing, string $requested): void
    {
        User::factory()->createOne(['username' => $existing]);

        $this->postJson(self::URL, [...self::validPayload(), 'username' => $requested])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['username']);

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function differentlyCasedDuplicates(): iterable
    {
        yield 'same case' => ['max', 'max'];

        yield 'requested capitalised' => ['max', 'Max'];

        yield 'existing capitalised' => ['Max', 'max'];

        yield 'mixed' => ['MaX.Mustermann', 'mAx.mUSTERMANN'];
    }

    #[DataProvider('differentlyCasedEmails')]
    public function test_email_must_be_unique_ignoring_case(string $existing, string $requested): void
    {
        User::factory()->createOne(['email' => $existing]);

        $this->postJson(self::URL, [...self::validPayload(), 'email' => $requested])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function differentlyCasedEmails(): iterable
    {
        yield 'same case' => ['max@example.com', 'max@example.com'];

        yield 'requested capitalised' => ['max@example.com', 'Max@Example.com'];

        yield 'existing capitalised' => ['Max@Example.com', 'max@example.com'];
    }

    public function test_other_users_with_different_credentials_do_not_block_registration(): void
    {
        User::factory()->createOne(['username' => 'maximilian', 'email' => 'maximilian@example.com']);

        $this->postJson(self::URL, self::validPayload())->assertCreated();

        $this->assertDatabaseCount('users', 2);
    }

    public function test_validation_messages_are_english(): void
    {
        $this->withHeader('Accept-Language', 'en');

        $this->postJson(self::URL, [...self::validPayload(), 'username' => null])
            ->assertUnprocessable()
            ->assertJsonPath('errors.username.0', 'The username field is required.');

        User::factory()->createOne(['username' => 'taken']);

        $this->postJson(self::URL, [...self::validPayload(), 'username' => 'Taken'])
            ->assertJsonPath('errors.username.0', 'The username has already been taken.');
    }

    public function test_validation_messages_are_german(): void
    {
        $this->withHeader('Accept-Language', 'de');

        $this->postJson(self::URL, [...self::validPayload(), 'username' => null])
            ->assertUnprocessable()
            ->assertJsonPath('errors.username.0', 'Das Feld Benutzername ist erforderlich.');

        User::factory()->createOne(['username' => 'vergeben']);

        $this->postJson(self::URL, [...self::validPayload(), 'username' => 'Vergeben'])
            ->assertJsonPath('errors.username.0', 'Benutzername ist bereits vergeben.');
    }

    public function test_taken_email_is_a_localized_422_on_the_email_field(): void
    {
        User::factory()->createOne(['email' => 'taken@example.com']);

        $this->withHeader('Accept-Language', 'en')
            ->postJson(self::URL, [...self::validPayload(), 'email' => 'taken@example.com'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'The email has already been taken.');

        $this->withHeader('Accept-Language', 'de')
            ->postJson(self::URL, [...self::validPayload(), 'email' => 'taken@example.com'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'E-Mail-Adresse ist bereits vergeben.');
    }

    public function test_sixth_registration_attempt_within_a_minute_is_throttled(): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->postJson(self::URL, [])->assertUnprocessable();
        }

        $this->postJson(self::URL, self::validPayload())->assertTooManyRequests();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_throttle_counts_per_ip_even_when_the_client_keeps_its_session(): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->postJson(self::URL, [
                ...self::validPayload(),
                'username' => "user{$attempt}",
                'email' => "user{$attempt}@example.com",
            ])->assertCreated();
            $this->assertAuthenticated();
        }

        $this->postJson(self::URL, self::validPayload())->assertTooManyRequests();

        $this->assertDatabaseCount('users', 5);
    }

    public function test_throttle_is_scoped_to_registration_and_the_client_ip(): void
    {
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->postJson(self::URL, [])->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->postJson(self::URL, self::validPayload())
            ->assertCreated();
    }

    /**
     * @return array<string, string>
     */
    private static function validPayload(): array
    {
        return [
            'username' => 'max.mustermann',
            'email' => 'max@example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ];
    }
}
