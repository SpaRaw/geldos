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

    private const string VICTIM = 'victim@example.test';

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

    public function test_the_bucket_follows_the_user_when_the_email_changes(): void
    {
        $user = $this->userWithPassword();
        $this->failedLoginsFor($user->email, 5);

        $user->forceFill(['email' => 'renamed@example.test'])->save();

        $this->failedLogin('renamed@example.test')->assertTooManyRequests();
    }

    /**
     * MySQL's utf8mb4_unicode_ci collation matches all of these to `victim@example.test`, so the login would
     * authenticate the victim under any of them. They must count against the victim's bucket.
     *
     * @return iterable<string, array{string}>
     */
    public static function collationEquivalentVariants(): iterable
    {
        $base = self::VICTIM;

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

    /**
     * Whether the variant reaches the victim depends on the collation (MySQL: yes, SQLite: no). Either way the
     * correct password under a variant must not get a fresh bucket and log in.
     */
    #[DataProvider('collationEquivalentVariants')]
    public function test_a_variant_of_the_victims_email_never_gets_a_fresh_bucket(string $variant): void
    {
        User::factory()->createOne(['email' => self::VICTIM, 'password' => self::PASSWORD]);
        $this->failedLoginsFor(self::VICTIM, 5);

        $response = $this->postJson(self::URL, ['email' => $variant, 'password' => self::PASSWORD]);

        User::query()->where('email', $variant)->exists()
            ? $response->assertTooManyRequests()
            : $response->assertUnprocessable();
        $this->assertGuest();
    }

    /**
     * Georgian Asomtavruli capitals (U+10A0..U+10C5) are collation-equal to Mkhedruli letters on MySQL, but
     * mb_strtolower maps them to Nuskhuri (U+2D00..), which the collation treats as different. The limiter must
     * look up the raw email like the login does, not only the lowercased one.
     */
    public function test_a_georgian_capital_variant_never_gets_a_fresh_bucket(): void
    {
        $victim = "\u{10D0}\u{10D0}\u{10D0}@example.test";
        $variant = "\u{10A0}\u{10D0}\u{10D0}@example.test";
        User::factory()->createOne(['email' => $victim, 'password' => self::PASSWORD]);
        $this->failedLoginsFor($victim, 5);

        $response = $this->postJson(self::URL, ['email' => $variant, 'password' => self::PASSWORD]);

        User::query()->where('email', $variant)->exists()
            ? $response->assertTooManyRequests()
            : $response->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_a_user_with_a_non_ascii_email_can_log_in(): void
    {
        $user = User::factory()->createOne(['email' => 'jürgen@example.test', 'password' => self::PASSWORD]);

        $this->successfulLogin($user)->assertNoContent();

        $this->assertAuthenticatedAs($user);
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

    public function test_the_twenty_first_login_from_one_ip_is_throttled_whatever_the_email(): void
    {
        for ($attempt = 0; $attempt < 20; ++$attempt) {
            $this->failedLogin("spray{$attempt}@example.test")->assertUnprocessable();
        }

        $throttled = $this->failedLogin('spray20@example.test');

        $throttled->assertTooManyRequests()->assertHeader('Retry-After');
        self::assertGreaterThan(0, (int) $throttled->headers->get('Retry-After'));
    }

    public function test_the_ip_limit_does_not_throttle_another_ip(): void
    {
        for ($attempt = 0; $attempt < 20; ++$attempt) {
            $this->failedLogin("spray{$attempt}@example.test")->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);

        $this->failedLogin('spray0@example.test')->assertUnprocessable();
    }

    public function test_a_successful_login_does_not_reset_the_ip_counter(): void
    {
        $user = $this->userWithPassword();

        for ($attempt = 0; $attempt < 19; ++$attempt) {
            $this->failedLogin("spray{$attempt}@example.test")->assertUnprocessable();
        }

        $this->successfulLogin($user)->assertNoContent();

        $this->failedLogin('spray-after@example.test')->assertTooManyRequests();
    }

    /**
     * The account bucket already answers 429 for an existing account (#99). Those answers must still count
     * against the IP, so probing many accounts with six requests each is capped.
     */
    public function test_throttled_requests_count_against_the_ip_limit(): void
    {
        $users = User::factory()->count(4)->create();

        foreach ($users as $user) {
            $this->failedLoginsFor($user->email, 5);
        }

        // 20 requests so far; the 21st is refused by the ip limit even for a fresh account.
        $fresh = $this->userWithPassword();

        $this->successfulLogin($fresh)->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_throttled_requests_alone_exhaust_the_ip_limit(): void
    {
        $user = $this->userWithPassword();
        $this->failedLoginsFor($user->email, 5);

        // 15 more requests are answered by the account bucket; they still use up the ip bucket.
        for ($attempt = 0; $attempt < 15; ++$attempt) {
            $this->failedLogin($user->email)->assertTooManyRequests();
        }

        $this->failedLogin('other@example.test')->assertTooManyRequests();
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
