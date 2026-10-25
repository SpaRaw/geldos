<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\ChallengeTwoFactorAction;
use App\Actions\Identity\ConfirmTotpAction;
use App\Actions\Identity\DisableTwoFactorAction;
use App\Actions\Identity\StartTotpSetupAction;
use App\Domain\Identity\TotpAuthenticator;
use App\Domain\Identity\TwoFactorMethod;
use App\Http\Controllers\Api\V1\Identity\ConfirmTotpController;
use App\Http\Controllers\Api\V1\Identity\DisableTwoFactorController;
use App\Http\Controllers\Api\V1\Identity\LoginController;
use App\Http\Controllers\Api\V1\Identity\StartTotpSetupController;
use App\Http\Controllers\Api\V1\Identity\TwoFactorChallengeController;
use App\Http\Requests\Api\V1\Identity\ConfirmPasswordRequest;
use App\Http\Requests\Api\V1\Identity\TotpCodeRequest;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SendsSpaRequests;
use Tests\TestCase;

#[CoversClass(StartTotpSetupController::class)]
#[CoversClass(ConfirmTotpController::class)]
#[CoversClass(DisableTwoFactorController::class)]
#[CoversClass(TwoFactorChallengeController::class)]
#[CoversClass(LoginController::class)]
#[CoversClass(ConfirmPasswordRequest::class)]
#[CoversClass(TotpCodeRequest::class)]
#[CoversClass(StartTotpSetupAction::class)]
#[CoversClass(ConfirmTotpAction::class)]
#[CoversClass(DisableTwoFactorAction::class)]
#[CoversClass(ChallengeTwoFactorAction::class)]
#[CoversClass(User::class)]
final class TwoFactorTotpTest extends TestCase
{
    use RefreshDatabase;
    use SendsSpaRequests;

    private const string PASSWORD = 'correct-horse-battery';

    private const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private const string NOW = '2026-10-25 12:00:10';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sendRequestsFromSpa();
        $this->travelTo(self::NOW);
    }

    public function test_two_factor_is_off_by_default_and_login_needs_no_code(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);

        self::assertNull($user->fresh()?->two_factor_method);
        self::assertFalse($user->hasTwoFactorEnabled());
        $this->login($user)->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_setup_returns_a_secret_and_an_otpauth_url_but_is_not_active_yet(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD, 'email' => 'ada@example.test']);

        $response = $this->actingAs($user)->postJson('/api/v1/two-factor/totp', ['password' => self::PASSWORD]);

        $response->assertOk()->assertExactJsonStructure(['secret', 'otpauth_url']);
        $secret = $response->json('secret');
        self::assertIsString($secret);
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $url = $response->json('otpauth_url');
        self::assertIsString($url);
        self::assertStringStartsWith('otpauth://totp/', $url);
        self::assertStringContainsString('secret=' . $secret, $url);
        self::assertStringContainsString('ada%40example.test', $url);

        $fresh = $user->fresh();
        self::assertNotNull($fresh);
        self::assertSame(TwoFactorMethod::Totp, $fresh->two_factor_method);
        self::assertNull($fresh->two_factor_confirmed_at);
        self::assertFalse($fresh->hasTwoFactorEnabled());
    }

    public function test_the_secret_is_encrypted_at_rest_and_never_serialized(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);
        $this->actingAs($user)->postJson('/api/v1/two-factor/totp', ['password' => self::PASSWORD])->assertOk();

        $fresh = $user->fresh();
        self::assertNotNull($fresh);
        $stored = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        self::assertIsString($stored);
        self::assertNotSame($fresh->two_factor_secret, $stored);
        self::assertSame($fresh->two_factor_secret, decrypt($stored, false));
        self::assertArrayNotHasKey('two_factor_secret', $fresh->toArray());
        self::assertArrayNotHasKey('two_factor_last_step', $fresh->toArray());
        $this->getJson('/api/v1/user')->assertOk()->assertJsonMissingPath('two_factor_secret');
    }

    public function test_an_unconfirmed_setup_does_not_change_the_login(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);
        $this->actingAs($user)->postJson('/api/v1/two-factor/totp', ['password' => self::PASSWORD])->assertOk();
        $this->app->make('auth')->forgetGuards();

        $this->login($user)->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_setup_with_a_wrong_password_is_rejected_and_changes_nothing(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);

        $this->actingAs($user)
            ->postJson('/api/v1/two-factor/totp', ['password' => 'not-the-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        self::assertNull($user->fresh()?->two_factor_method);
    }

    public function test_setup_is_refused_while_two_factor_is_active(): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)
            ->postJson('/api/v1/two-factor/totp', ['password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        self::assertSame(self::SECRET, $user->fresh()?->two_factor_secret);
    }

    public function test_starting_again_replaces_an_unconfirmed_secret(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);
        $first = $this->actingAs($user)->postJson('/api/v1/two-factor/totp', ['password' => self::PASSWORD])->json('secret');
        $second = $this->actingAs($user)->postJson('/api/v1/two-factor/totp', ['password' => self::PASSWORD])->json('secret');

        self::assertNotSame($first, $second);
        self::assertSame($second, $user->fresh()?->two_factor_secret);
    }

    public function test_confirming_with_a_valid_code_activates_two_factor(): void
    {
        $user = $this->userWithPendingSetup();

        $this->actingAs($user)->postJson('/api/v1/two-factor/totp/confirm', ['code' => $this->code()])->assertNoContent();

        $fresh = $user->fresh();
        self::assertNotNull($fresh);
        self::assertTrue($fresh->hasTwoFactorEnabled());
        self::assertSame(TwoFactorMethod::Totp, $fresh->two_factor_method);
        self::assertSame(now()->getTimestamp(), $fresh->two_factor_confirmed_at?->getTimestamp());
        self::assertSame(intdiv(now()->getTimestamp(), 30), $fresh->two_factor_last_step);
    }

    public function test_confirming_with_a_wrong_code_is_rejected(): void
    {
        $user = $this->userWithPendingSetup();
        $wrong = $this->code() === '000000' ? '000001' : '000000';

        $this->actingAs($user)
            ->postJson('/api/v1/two-factor/totp/confirm', ['code' => $wrong])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => trans('auth.two_factor_invalid')]);

        self::assertFalse($user->fresh()?->hasTwoFactorEnabled());
    }

    public function test_confirming_without_a_started_setup_is_rejected(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);

        $this->actingAs($user)
            ->postJson('/api/v1/two-factor/totp/confirm', ['code' => '123456'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    public function test_confirming_an_active_setup_again_is_rejected(): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)
            ->postJson('/api/v1/two-factor/totp/confirm', ['code' => $this->code()])
            ->assertUnprocessable();
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidCodes(): iterable
    {
        yield 'missing' => [null, 'required'];

        yield 'too short' => ['12345', 'regex'];

        yield 'too long' => ['1234567', 'regex'];

        yield 'letters' => ['12a456', 'regex'];

        yield 'spaces' => ['123 456', 'regex'];

        yield 'array' => [['123456'], 'string'];

        yield 'integer' => [123456, 'string'];
    }

    #[DataProvider('invalidCodes')]
    public function test_malformed_codes_are_rejected_by_validation(mixed $code, string $rule): void
    {
        $user = $this->userWithPendingSetup();
        $payload = $code === null ? [] : ['code' => $code];

        $this->actingAs($user)->postJson('/api/v1/two-factor/totp/confirm', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => $this->validationMessage($rule)]);
    }

    public function test_disabling_requires_the_password_and_clears_every_column(): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)->deleteJson('/api/v1/two-factor', ['password' => 'not-the-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        self::assertTrue($user->fresh()?->hasTwoFactorEnabled());

        $this->actingAs($user)->deleteJson('/api/v1/two-factor', ['password' => self::PASSWORD])->assertNoContent();

        $row = DB::table('users')->where('id', $user->id)->first();
        self::assertNotNull($row);
        self::assertNull($row->two_factor_method);
        self::assertNull($row->two_factor_secret);
        self::assertNull($row->two_factor_confirmed_at);
        self::assertNull($row->two_factor_last_step);
    }

    public function test_login_needs_no_code_after_two_factor_was_disabled(): void
    {
        $user = $this->userWithTwoFactor();
        $this->actingAs($user)->deleteJson('/api/v1/two-factor', ['password' => self::PASSWORD])->assertNoContent();
        $this->app->make('auth')->forgetGuards();

        $this->login($user)->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function invalidPasswordPayloads(): iterable
    {
        foreach (['POST' => '/api/v1/two-factor/totp', 'DELETE' => '/api/v1/two-factor'] as $method => $url) {
            yield "{$method} missing" => [$method, $url, []];

            yield "{$method} array" => [$method, $url, ['password' => [self::PASSWORD]]];

            yield "{$method} oversized" => [$method, $url, ['password' => str_repeat('a', 256)]];
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidPasswordPayloads')]
    public function test_the_password_is_validated_on_setup_and_disable(string $method, string $url, array $payload): void
    {
        $user = $this->userWithTwoFactor();

        $this->actingAs($user)->json($method, $url, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        self::assertTrue($user->fresh()?->hasTwoFactorEnabled());
    }

    public function test_the_management_routes_need_a_session(): void
    {
        $this->postJson('/api/v1/two-factor/totp', ['password' => self::PASSWORD])->assertUnauthorized();
        $this->postJson('/api/v1/two-factor/totp/confirm', ['code' => '123456'])->assertUnauthorized();
        $this->deleteJson('/api/v1/two-factor', ['password' => self::PASSWORD])->assertUnauthorized();
    }

    public function test_the_management_routes_are_rate_limited(): void
    {
        $user = $this->userWithTwoFactor();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->deleteJson('/api/v1/two-factor', ['password' => 'not-the-password'])->assertUnprocessable();
        }

        $this->actingAs($user)->deleteJson('/api/v1/two-factor', ['password' => self::PASSWORD])->assertTooManyRequests();
        self::assertTrue($user->fresh()?->hasTwoFactorEnabled());
    }

    public function test_the_full_login_flow_holds_the_session_back_until_the_code_is_given(): void
    {
        $user = $this->userWithTwoFactor();

        $this->login($user)->assertOk()->assertExactJson(['two_factor' => 'totp']);
        $this->assertGuest();
        $this->getJson('/api/v1/user')->assertUnauthorized();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertNoContent();

        $this->assertAuthenticatedAs($user);
        $this->getJson('/api/v1/user')->assertOk()->assertJsonPath('id', $user->id);
    }

    public function test_a_wrong_password_for_a_two_factor_user_gives_the_usual_error(): void
    {
        $user = $this->userWithTwoFactor();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'not-the-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => trans('auth.failed')]);
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_a_wrong_code_is_rejected_and_the_user_stays_logged_out(): void
    {
        $user = $this->userWithTwoFactor();
        $wrong = $this->code() === '000000' ? '000001' : '000000';
        $this->login($user)->assertOk();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $wrong])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => trans('auth.two_factor_invalid')]);

        $this->assertGuest();
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_challenge_without_a_pending_login_is_rejected(): void
    {
        $this->userWithTwoFactor();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => trans('auth.two_factor_invalid')]);

        $this->assertGuest();
    }

    public function test_a_code_cannot_be_reused_within_its_time_window(): void
    {
        $user = $this->userWithTwoFactor();
        $code = $this->code();
        $this->login($user)->assertOk();
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code])->assertNoContent();
        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->app->make('auth')->forgetGuards();

        $this->login($user)->assertOk();
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code])->assertUnprocessable();
        $this->assertGuest();

        $this->travel(30)->seconds();
        $this->login($user)->assertOk();
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_code_used_to_confirm_the_setup_cannot_log_in(): void
    {
        $user = $this->userWithPendingSetup();
        $code = $this->code();
        $this->actingAs($user)->postJson('/api/v1/two-factor/totp/confirm', ['code' => $code])->assertNoContent();
        $this->app->make('auth')->forgetGuards();
        $this->login($user)->assertOk();
        $this->assertGuest();
        $this->login($user)->assertOk();
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_the_pending_login_expires_after_five_minutes(): void
    {
        $user = $this->userWithTwoFactor();
        $this->login($user)->assertOk();

        $this->travel(5)->minutes();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_the_pending_login_is_still_valid_just_before_five_minutes(): void
    {
        $user = $this->userWithTwoFactor();
        $this->login($user)->assertOk();

        $this->travel(299)->seconds();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_challenge_is_rate_limited_to_five_attempts_a_minute(): void
    {
        $user = $this->userWithTwoFactor();
        $wrong = $this->code() === '000000' ? '000001' : '000000';
        $this->login($user)->assertOk();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $wrong])->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_five_wrong_codes_lock_the_user_even_across_fresh_logins(): void
    {
        $user = $this->userWithTwoFactor();
        $wrong = $this->code() === '000000' ? '000001' : '000000';
        $this->login($user)->assertOk();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $wrong])->assertUnprocessable();
        }

        $this->travel(61)->seconds();
        $this->login($user)->assertOk();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $wrong])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertTooManyRequests();
        $this->assertGuest();

        $this->travel(15)->minutes();
        $this->login($user)->assertOk();
        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_correct_password_does_not_reset_the_login_limiter_for_two_factor_users(): void
    {
        $user = $this->userWithTwoFactor();

        for ($i = 0; $i < 5; $i++) {
            $this->login($user)->assertOk();
        }

        $this->login($user)->assertTooManyRequests();
    }

    public function test_the_session_id_changes_when_the_challenge_succeeds(): void
    {
        $user = $this->userWithTwoFactor();
        $this->login($user)->assertOk();
        $before = $this->app->make(Session::class)->getId();

        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertNoContent();

        self::assertNotSame($before, $this->app->make(Session::class)->getId());
    }

    public function test_the_setup_secret_is_not_cacheable(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);

        $response = $this->actingAs($user)->postJson('/api/v1/two-factor/totp', ['password' => self::PASSWORD]);

        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_long_lived_cookie_is_issued_only_when_remember_was_requested(): void
    {
        $user = $this->userWithTwoFactor();
        $this->login($user, remember: true)->assertOk();

        $response = $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()]);

        $response->assertNoContent();
        self::assertTrue($this->hasRememberCookie($response));
    }

    public function test_no_remember_cookie_without_remember(): void
    {
        $user = $this->userWithTwoFactor();
        $this->login($user)->assertOk();

        $response = $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()]);

        $response->assertNoContent();
        self::assertFalse($this->hasRememberCookie($response));
    }

    public function test_a_pending_login_dies_when_two_factor_is_disabled_meanwhile(): void
    {
        $user = $this->userWithTwoFactor();
        $this->login($user)->assertOk();
        DB::table('users')->where('id', $user->id)->update(['two_factor_method' => null, 'two_factor_confirmed_at' => null]);

        $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->code()])->assertUnprocessable();

        $this->assertGuest();
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidChallengeCodes(): iterable
    {
        yield 'missing' => [null, 'required'];

        yield 'short' => ['123', 'regex'];

        yield 'array' => [['123456'], 'string'];

        yield 'integer' => [123456, 'string'];
    }

    #[DataProvider('invalidChallengeCodes')]
    public function test_the_challenge_validates_the_code_format(mixed $code, string $rule): void
    {
        $this->postJson('/api/v1/auth/two-factor-challenge', $code === null ? [] : ['code' => $code])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => $this->validationMessage($rule)]);
    }

    public function test_the_code_rule_rejects_a_trailing_newline(): void
    {
        // The TrimStrings middleware strips the newline from real requests. The rule must hold on its own.
        $validator = Validator::make(['code' => "123456\n"], new TotpCodeRequest()->rules());

        self::assertTrue($validator->fails());
        self::assertTrue($validator->errors()->has('code'));
    }

    public function test_the_messages_exist_in_both_languages(): void
    {
        foreach (['de', 'en'] as $locale) {
            foreach (['auth.two_factor_invalid', 'auth.two_factor_already_enabled', 'auth.two_factor_locked', 'validation.current_password', 'validation.attributes.code'] as $key) {
                self::assertNotSame($key, trans($key, [], $locale), "{$locale} lacks {$key}");
            }
        }
    }

    private function validationMessage(string $rule): string
    {
        $translator = $this->app->make('translator');

        return $translator->string("validation.{$rule}", ['attribute' => $translator->string('validation.attributes.code')]);
    }

    private function code(): string
    {
        return $this->app->make(TotpAuthenticator::class)->codeAt(self::SECRET, now()->getTimestamp());
    }

    private function userWithPendingSetup(): User
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);
        $user->two_factor_method = TwoFactorMethod::Totp;
        $user->two_factor_secret = self::SECRET;
        $user->save();

        return $user;
    }

    private function userWithTwoFactor(): User
    {
        $user = $this->userWithPendingSetup();
        $user->two_factor_confirmed_at = now();
        $user->save();

        return $user;
    }

    /**
     * @return TestResponse<Response>
     */
    private function login(User $user, bool $remember = false): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD, 'remember' => $remember]);
    }

    /**
     * @param TestResponse<Response> $response
     */
    private function hasRememberCookie(TestResponse $response): bool
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if (str_starts_with($cookie->getName(), 'remember_web_')) {
                return true;
            }
        }

        return false;
    }
}
