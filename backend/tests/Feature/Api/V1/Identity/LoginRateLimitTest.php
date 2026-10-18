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
