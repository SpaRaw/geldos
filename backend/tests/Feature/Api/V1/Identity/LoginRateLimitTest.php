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
     * MySQL's utf8mb4_unicode_ci collation treats these as the same account as `victim@example.test`.
     *
     * @return iterable<string, array{string}>
     */
    public static function collationEquivalentVariants(): iterable
    {
        yield 'acute accent' => ['víctim@example.test'];

        yield 'diaeresis' => ['vïctim@example.test'];

        yield 'fullwidth letter' => ['vｉctim@example.test'];

        yield 'uppercase accent' => ['VÍCTIM@example.test'];

        yield 'fullwidth consonant' => ['viｃtim@example.test'];
    }

    #[DataProvider('collationEquivalentVariants')]
    public function test_accent_variants_of_an_email_share_one_bucket(string $variant): void
    {
        $this->failedLoginsFor('victim@example.test', 5);

        $this->failedLogin($variant)->assertTooManyRequests();
    }

    public function test_every_variant_attempt_counts_against_the_same_bucket(): void
    {
        $variants = ['víctim@example.test', 'vïctim@example.test', 'vｉctim@example.test', 'vîctim@example.test', 'victim@example.test'];

        foreach ($variants as $variant) {
            $this->failedLogin($variant)->assertUnprocessable();
        }

        $this->failedLogin('víctim@example.test')->assertTooManyRequests();
    }

    public function test_a_successful_login_under_a_variant_clears_the_shared_counter(): void
    {
        $user = User::factory()->createOne(['email' => 'víctim@example.test', 'password' => self::PASSWORD]);
        $this->failedLoginsFor('victim@example.test', 4);

        $this->successfulLogin($user)->assertNoContent();

        $this->failedLoginsFor('victim@example.test', 5);
        $this->failedLogin('victim@example.test')->assertTooManyRequests();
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
