<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\LoginAction;
use App\Http\Controllers\Api\V1\Identity\LoginController;
use App\Http\Requests\Api\V1\Identity\LoginRequest;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SendsSpaRequests;
use Tests\TestCase;

#[CoversClass(LoginController::class)]
#[CoversClass(LoginRequest::class)]
#[CoversClass(LoginAction::class)]
final class LoginTest extends TestCase
{
    use RefreshDatabase;
    use SendsSpaRequests;

    private const string URL = '/api/v1/auth/login';

    private const string PASSWORD = 'correct-horse-battery';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sendRequestsFromSpa();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'missing email' => [['password' => self::PASSWORD], 'email'];

        yield 'malformed email' => [['email' => 'not-an-email', 'password' => self::PASSWORD], 'email'];

        yield 'array email' => [['email' => ['ada@example.test'], 'password' => self::PASSWORD], 'email'];

        yield 'non ascii email' => [['email' => 'víctim@example.test', 'password' => self::PASSWORD], 'email'];

        yield 'oversized email' => [['email' => str_repeat('a', 256) . '@example.test', 'password' => self::PASSWORD], 'email'];

        yield 'missing password' => [['email' => 'ada@example.test'], 'password'];

        yield 'array password' => [['email' => 'ada@example.test', 'password' => [self::PASSWORD]], 'password'];

        yield 'oversized password' => [['email' => 'ada@example.test', 'password' => str_repeat('a', 256)], 'password'];

        yield 'non boolean remember' => [['email' => 'ada@example.test', 'password' => self::PASSWORD, 'remember' => 'maybe'], 'remember'];
    }

    public function test_valid_credentials_return_no_content_and_start_an_authenticated_session(): void
    {
        $user = $this->userWithPassword();

        $response = $this->postJson(self::URL, ['email' => $user->email, 'password' => self::PASSWORD]);

        $response->assertNoContent();
        self::assertSame('', $response->getContent());
        $this->assertAuthenticatedAs($user);
        $this->getJson('/api/v1/user')
            ->assertOk()
            ->assertExactJsonStructure(['id', 'username', 'email', 'email_verified_at'])
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email)
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('remember_token');
    }

    public function test_the_session_id_is_regenerated_on_login(): void
    {
        $user = $this->userWithPassword();
        $oldSessionId = Str::random(40);
        $sessionCookie = config()->string('session.cookie');

        // JSON requests only send cookies when asked to.
        $this->withCredentials()->withCookie($sessionCookie, $oldSessionId);

        $this->getJson('/api/v1/user')->assertUnauthorized();
        self::assertSame($oldSessionId, $this->sessionStore()->getId(), 'precondition: the request used the given session');

        $this->postJson(self::URL, ['email' => $user->email, 'password' => self::PASSWORD])->assertNoContent();

        self::assertNotSame($oldSessionId, $this->sessionStore()->getId());
    }

    public function test_wrong_password_and_unknown_email_give_identical_validation_errors(): void
    {
        // Symfony's Request::create (used by the test client) defaults Accept-Language to en-us, so ask for German explicitly.
        $this->withHeader('Accept-Language', 'de');
        $user = $this->userWithPassword();
        $message = trans('auth.failed');
        self::assertNotSame('auth.failed', $message, 'the translation must exist');

        $wrongPassword = $this->postJson(self::URL, ['email' => $user->email, 'password' => 'not-the-password']);
        $unknownEmail = $this->postJson(self::URL, ['email' => 'nobody@example.test', 'password' => 'not-the-password']);

        $wrongPassword->assertUnprocessable()
            ->assertExactJson(['message' => $message, 'errors' => ['email' => [$message]]])
            ->assertDontSee('not-the-password');
        $unknownEmail->assertUnprocessable();
        self::assertSame($wrongPassword->json(), $unknownEmail->json());
        $this->assertGuest();
    }

    public function test_the_failure_message_is_translated_to_german_and_english(): void
    {
        $english = trans('auth.failed', [], 'en');
        $german = trans('auth.failed', [], 'de');

        self::assertNotSame('auth.failed', $english);
        self::assertNotSame('auth.failed', $german);
        self::assertNotSame($english, $german);
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_rejected_per_field(array $payload, string $field): void
    {
        $this->postJson(self::URL, $payload)->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertGuest();
    }

    public function test_an_oversized_email_reports_the_max_length_error(): void
    {
        // Symfony's Request::create (used by the test client) defaults Accept-Language to en-us, so ask for German explicitly.
        $this->withHeader('Accept-Language', 'de');
        $translator = $this->app->make('translator');
        $message = $translator->string('validation.max.string', [
            'attribute' => $translator->string('validation.attributes.email'),
            'max' => 255,
        ]);
        self::assertNotSame('validation.max.string', $message, 'the translation must exist');

        $this->postJson(self::URL, ['email' => str_repeat('a', 256) . '@example.test', 'password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => $message]);

        $this->assertGuest();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'german' => ['de'];

        yield 'english' => ['en'];
    }

    #[DataProvider('locales')]
    public function test_every_login_validation_rule_has_a_message_in_both_languages(string $locale): void
    {
        $messages = require lang_path("{$locale}/validation.php");
        self::assertIsArray($messages);

        foreach (['required', 'string', 'ascii', 'email', 'max.string', 'boolean', 'attributes.email', 'attributes.password', 'attributes.remember'] as $key) {
            self::assertTrue(Arr::has($messages, $key), "{$locale}/validation.php lacks {$key}");
        }
    }

    public function test_unverified_users_can_log_in(): void
    {
        $user = User::factory()->unverified()->createOne(['password' => self::PASSWORD]);

        $this->postJson(self::URL, ['email' => $user->email, 'password' => self::PASSWORD])->assertNoContent();

        $this->assertAuthenticatedAs($user);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function rememberFlags(): iterable
    {
        yield 'remember me' => [true];

        yield 'session only' => [false];
    }

    #[DataProvider('rememberFlags')]
    public function test_a_long_lived_cookie_is_issued_only_when_remember_is_requested(bool $remember): void
    {
        $user = $this->userWithPassword();

        $response = $this->postJson(self::URL, ['email' => $user->email, 'password' => self::PASSWORD, 'remember' => $remember]);

        $response->assertNoContent();
        self::assertSame($remember, self::hasRememberCookie($response));
    }

    public function test_passwords_are_never_logged(): void
    {
        Event::fake([MessageLogged::class]);
        $user = $this->userWithPassword();

        $this->postJson(self::URL, ['email' => $user->email, 'password' => self::PASSWORD . '-wrong'])->assertUnprocessable();
        $this->postJson(self::URL, ['email' => $user->email, 'password' => self::PASSWORD])->assertNoContent();

        Event::assertNotDispatched(
            MessageLogged::class,
            static fn(MessageLogged $log): bool => str_contains($log->message . json_encode($log->context, JSON_THROW_ON_ERROR), self::PASSWORD),
        );
    }

    public function test_a_stateful_login_without_a_csrf_token_is_rejected(): void
    {
        $user = $this->userWithPassword();
        $credentials = ['email' => $user->email, 'password' => self::PASSWORD];
        $token = $this->enforceCsrfProtection();

        $this->postJson(self::URL, $credentials)->assertStatus(419);
        $this->assertGuest();

        $this->withHeader('X-CSRF-TOKEN', $token)->postJson(self::URL, $credentials)->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    private function userWithPassword(): User
    {
        return User::factory()->createOne(['password' => self::PASSWORD]);
    }

    private function sessionStore(): Session
    {
        return $this->app->make(Session::class);
    }

    /**
     * @param TestResponse<Response> $response
     */
    private static function hasRememberCookie(TestResponse $response): bool
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if (str_starts_with($cookie->getName(), 'remember_web_')) {
                return true;
            }
        }

        return false;
    }
}
