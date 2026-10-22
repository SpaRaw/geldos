<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Http\Controllers\Api\V1\Identity\LoginController;
use App\Http\RateLimiting\LoginRateLimit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SendsSpaRequests;
use Tests\TestCase;

#[CoversClass(LoginRateLimit::class)]
#[CoversClass(LoginController::class)]
final class LoginRateLimitTest extends TestCase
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

    public function test_the_sixth_attempt_within_a_minute_is_throttled_with_retry_after(): void
    {
        $user = $this->userWithPassword();

        $this->failedLoginsFor($user->email, 5);
        $throttled = $this->failedLogin($user->email);

        $throttled->assertTooManyRequests()->assertHeader('Retry-After');
        $retryAfter = (int) $throttled->headers->get('Retry-After');
        self::assertGreaterThan(0, $retryAfter);
        self::assertLessThanOrEqual(60, $retryAfter);
    }

    public function test_correct_credentials_are_refused_while_throttled(): void
    {
        $user = $this->userWithPassword();
        $this->failedLoginsFor($user->email, 5);

        $this->successfulLogin($user)->assertTooManyRequests();

        $this->assertGuest();
    }

    public function test_a_successful_login_clears_the_counter(): void
    {
        $user = $this->userWithPassword();
        $this->failedLoginsFor($user->email, 4);

        $this->successfulLogin($user)->assertNoContent();

        $this->failedLoginsFor($user->email, 5);
        $this->failedLogin($user->email)->assertTooManyRequests();
    }

    public function test_the_counter_ignores_email_case(): void
    {
        $user = $this->userWithPassword();
        $this->failedLoginsFor(mb_strtoupper($user->email), 5);

        $this->failedLogin(mb_strtolower($user->email))->assertTooManyRequests();
    }

    /**
     * MySQL's utf8mb4_unicode_ci collation matches all of these to `victim@example.test`, but each one
     * would get its own rate limit bucket. The login must reject them before it checks any credentials.
     *
     * @return iterable<string, array{string}>
     */
    public static function collationEquivalentVariants(): iterable
    {
        $base = 'victim@example.test';

        for ($position = 1; $position <= 7; ++$position) {
            yield "combining grapheme joiner at position {$position}" => [mb_substr($base, 0, $position) . "\u{034F}" . mb_substr($base, $position)];
        }

        yield 'several joiners in a row' => ["vi\u{034F}\u{034F}\u{034F}ctim@example.test"];

        yield 'letterlike script capital i' => ['vℐctim@example.test'];

        yield 'acute accent' => ['víctim@example.test'];

        yield 'diaeresis' => ['vïctim@example.test'];

        yield 'fullwidth letter' => ['vｉctim@example.test'];

        yield 'uppercase accent' => ['VÍCTIM@example.test'];
    }

    #[DataProvider('collationEquivalentVariants')]
    public function test_collation_equivalent_variants_are_rejected_instead_of_getting_a_fresh_bucket(string $variant): void
    {
        $this->userWithPassword();

        $this->failedLogin($variant)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => $this->asciiMessage()]);

        $this->assertGuest();
    }

    #[DataProvider('collationEquivalentVariants')]
    public function test_the_correct_password_does_not_log_in_under_a_variant(string $variant): void
    {
        // Stored as typed, like the database would match it with a case and accent insensitive collation.
        $user = User::factory()->createOne(['email' => $variant, 'password' => self::PASSWORD]);

        $this->successfulLogin($user)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => $this->asciiMessage()]);

        $this->assertGuest();
    }

    public function test_other_emails_are_not_throttled(): void
    {
        $user = $this->userWithPassword();
        $this->failedLoginsFor($user->email, 5);

        $this->failedLogin('someone-else@example.test')->assertUnprocessable();
    }

    public function test_other_ip_addresses_are_not_throttled(): void
    {
        $user = $this->userWithPassword();
        $this->failedLoginsFor($user->email, 5);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);

        $this->failedLogin($user->email)->assertUnprocessable();
    }

    public function test_malformed_input_counts_against_a_shared_bucket_instead_of_erroring(): void
    {
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->postJson(self::URL, ['email' => ['a@example.test'], 'password' => 'x'])->assertUnprocessable();
        }

        $this->postJson(self::URL, ['email' => ['a@example.test'], 'password' => 'x'])->assertTooManyRequests();
    }

    private function asciiMessage(): string
    {
        $translator = $this->app->make('translator');
        $message = $translator->string('validation.ascii', ['attribute' => $translator->string('validation.attributes.email')]);
        self::assertNotSame('validation.ascii', $message, 'the translation must exist');

        return $message;
    }

    private function userWithPassword(): User
    {
        return User::factory()->createOne(['password' => self::PASSWORD]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function failedLogin(string $email): TestResponse
    {
        return $this->postJson(self::URL, ['email' => $email, 'password' => 'not-the-password']);
    }

    private function failedLoginsFor(string $email, int $times): void
    {
        for ($attempt = 0; $attempt < $times; ++$attempt) {
            $this->failedLogin($email)->assertUnprocessable();
        }
    }

    /**
     * @return TestResponse<Response>
     */
    private function successfulLogin(User $user): TestResponse
    {
        return $this->postJson(self::URL, ['email' => $user->email, 'password' => self::PASSWORD]);
    }
}
