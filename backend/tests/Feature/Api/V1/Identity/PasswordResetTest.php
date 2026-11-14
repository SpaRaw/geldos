<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\ResetPasswordAction;
use App\Actions\Identity\SendPasswordResetLinkAction;
use App\Http\Controllers\Api\V1\Identity\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Identity\ResetPasswordController;
use App\Http\Requests\Api\V1\Identity\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\Identity\ResetPasswordRequest;
use App\Jobs\SendPasswordResetNotification;
use App\Models\User;
use App\Notifications\PasswordResetLink;
use App\Providers\AppServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Tests\TestCase;

#[CoversClass(ForgotPasswordController::class)]
#[CoversClass(ResetPasswordController::class)]
#[CoversClass(SendPasswordResetLinkAction::class)]
#[CoversClass(ResetPasswordAction::class)]
#[CoversClass(ForgotPasswordRequest::class)]
#[CoversClass(ResetPasswordRequest::class)]
#[CoversClass(PasswordResetLink::class)]
#[CoversClass(SendPasswordResetNotification::class)]
#[CoversClass(User::class)]
#[CoversClass(AppServiceProvider::class)]
final class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const string FORGOT = '/api/v1/auth/forgot-password';

    private const string RESET = '/api/v1/auth/reset-password';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://localhost');
    }

    public function test_forgot_password_answers_identically_for_known_and_unknown_email(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'max@example.com']);

        $known = $this->postJson(self::FORGOT, ['email' => 'max@example.com']);
        $unknown = $this->postJson(self::FORGOT, ['email' => 'nobody@example.com']);

        $known->assertStatus(202);
        $unknown->assertStatus(202);
        self::assertSame($known->getContent(), $unknown->getContent());
    }

    public function test_notification_is_sent_only_for_known_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'max@example.com']);

        $this->postJson(self::FORGOT, ['email' => 'nobody@example.com'])
            ->assertStatus(202)
            ->assertExactJson(['message' => __('auth.reset_link_sent')]);
        Notification::assertNothingSent();

        $this->postJson(self::FORGOT, ['email' => 'MAX@example.com'])
            ->assertStatus(202)
            ->assertExactJson(['message' => __('auth.reset_link_sent')]);
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_mail_is_queued_so_mail_errors_cannot_change_the_response(): void
    {
        Queue::fake();
        User::factory()->create(['email' => 'max@example.com']);

        $this->postJson(self::FORGOT, ['email' => 'max@example.com'])->assertStatus(202);

        Queue::assertPushed(SendPasswordResetNotification::class);
    }

    public function test_queued_job_payload_is_encrypted_so_the_token_is_not_stored_in_plaintext(): void
    {
        config()->set('queue.default', 'database');
        User::factory()->create(['email' => 'max@example.com']);

        $this->postJson(self::FORGOT, ['email' => 'max@example.com'])->assertStatus(202);

        $payload = DB::table('jobs')->value('payload');
        self::assertIsString($payload);
        $command = data_get(json_decode($payload, true, flags: JSON_THROW_ON_ERROR), 'data.command');
        self::assertIsString($command);
        self::assertStringNotContainsString('SendPasswordResetNotification', $command);
        self::assertStringNotContainsString('token', $command);
    }

    public function test_reset_token_lifetime_is_60_minutes(): void
    {
        self::assertSame(60, config()->integer('auth.passwords.users.expire'));
    }

    public function test_input_limits_give_422(): void
    {
        $long = str_repeat('a', 250) . '@example.com';

        $this->postJson(self::FORGOT, ['email' => $long])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(self::RESET, self::payload('t', ['email' => $long]))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(self::RESET, self::payload(str_repeat('t', 256)))->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_throttled_broker_still_answers_202(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'max@example.com']);

        $this->postJson(self::FORGOT, ['email' => 'max@example.com'])->assertStatus(202);
        $this->postJson(self::FORGOT, ['email' => 'max@example.com'])->assertStatus(202);

        Notification::assertCount(1);
    }

    public function test_mail_link_points_to_the_spa_route(): void
    {
        Notification::fake();
        config()->set(['app.url' => 'https://api.geldos.example', 'app.frontend_url' => 'https://geldos.example/']);
        $user = User::factory()->create(['email' => 'max@example.com']);

        $this->postJson(self::FORGOT, ['email' => 'max@example.com'])->assertStatus(202);

        Notification::assertSentTo($user, ResetPassword::class, static function (ResetPassword $n) use ($user): bool {
            $mail = $n->toMail($user);
            self::assertInstanceOf(MailMessage::class, $mail);
            $url = $mail->actionUrl;
            self::assertNotNull($url);

            return str_starts_with($url, 'https://geldos.example/reset-password?token=')
                && str_contains($url, '&email=max%40example.com');
        });
    }

    public function test_mail_text_is_translated(): void
    {
        $user = User::factory()->create(['email' => 'max@example.com']);

        app()->setLocale('de');
        $de = PasswordResetLink::mail($user, 'tok');
        app()->setLocale('en');
        $en = PasswordResetLink::mail($user, 'tok');

        self::assertNotSame($en->subject, $de->subject);
        self::assertNotSame($en->actionText, $de->actionText);
        self::assertSame(['You are receiving this email because we got a password reset request for your account.'], $en->introLines);
        self::assertSame(['Dieser Link läuft in 60 Minuten ab.', 'Falls du das nicht angefordert hast, ist keine weitere Aktion nötig.'], $de->outroLines);
    }

    public function test_url_builder_rejects_a_notifiable_that_cannot_reset_passwords(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PasswordResetLink::url(new stdClass(), 'tok');
    }

    public function test_forgot_password_validates_email(): void
    {
        $this->postJson(self::FORGOT, [])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(self::FORGOT, ['email' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(self::FORGOT, ['email' => ['a@b.de']])->assertUnprocessable();
    }

    /**
     * Registration and login accept non-ASCII emails (#99), so recovery must accept them too.
     */
    public function test_a_user_with_a_non_ascii_email_can_request_a_reset_link_and_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'jürgen@example.com']);

        $this->postJson(self::FORGOT, ['email' => 'jürgen@example.com'])->assertStatus(202);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->postJson(self::RESET, self::payload(Password::createToken($user), ['email' => 'jürgen@example.com']))
            ->assertNoContent();
        self::assertTrue(Hash::check('new-password-123', $user->refresh()->password));
    }

    public function test_reset_changes_password_rotates_remember_token_and_returns_204(): void
    {
        $user = User::factory()->create(['email' => 'max@example.com', 'remember_token' => 'old-token']);
        $token = Password::createToken($user);

        $this->postJson(self::RESET, self::payload($token))->assertNoContent();

        $user->refresh();
        self::assertTrue(Hash::check('new-password-123', $user->password));
        self::assertNotSame('old-token', $user->remember_token);
        self::assertSame(60, mb_strlen($user->remember_token));
    }

    public function test_reset_is_case_insensitive_on_email(): void
    {
        $user = User::factory()->create(['email' => 'max@example.com']);
        $token = Password::createToken($user);

        $this->postJson(self::RESET, self::payload($token, ['email' => 'MAX@Example.com']))->assertNoContent();
    }

    public function test_bad_token_gives_422_and_keeps_password(): void
    {
        $user = User::factory()->create(['email' => 'max@example.com']);
        $old = $user->password;
        Password::createToken($user);

        $this->postJson(self::RESET, self::payload('wrong'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        self::assertSame($old, $user->refresh()->password);
    }

    public function test_unknown_email_gives_the_same_422_as_bad_token(): void
    {
        $user = User::factory()->create(['email' => 'max@example.com']);
        $token = Password::createToken($user);

        $bad = $this->postJson(self::RESET, self::payload('wrong'));
        $unknown = $this->postJson(self::RESET, self::payload($token, ['email' => 'nobody@example.com']));

        $unknown->assertUnprocessable();
        self::assertSame($bad->getContent(), $unknown->getContent());
    }

    public function test_token_is_single_use(): void
    {
        $user = User::factory()->create(['email' => 'max@example.com']);
        $token = Password::createToken($user);

        $this->postJson(self::RESET, self::payload($token))->assertNoContent();
        $this->postJson(self::RESET, self::payload($token, [
            'password' => 'other-password-456',
            'password_confirmation' => 'other-password-456',
        ]))->assertUnprocessable();

        self::assertTrue(Hash::check('new-password-123', $user->refresh()->password));
    }

    public function test_expired_token_gives_422(): void
    {
        $user = User::factory()->create(['email' => 'max@example.com']);
        $token = Password::createToken($user);

        $this->travel(61)->minutes();

        $this->postJson(self::RESET, self::payload($token))->assertUnprocessable();
    }

    public function test_token_still_valid_before_ttl(): void
    {
        $user = User::factory()->create(['email' => 'max@example.com']);
        $token = Password::createToken($user);

        $this->travel(59)->minutes();

        $this->postJson(self::RESET, self::payload($token))->assertNoContent();
    }

    public function test_weak_or_unconfirmed_password_gives_422(): void
    {
        $user = User::factory()->create(['email' => 'max@example.com']);
        $token = Password::createToken($user);

        $this->postJson(self::RESET, self::payload($token, ['password' => 'short', 'password_confirmation' => 'short']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson(self::RESET, self::payload($token, ['password_confirmation' => 'different-123']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson(self::RESET, [])->assertUnprocessable()
            ->assertJsonValidationErrors(['token', 'email', 'password']);
    }

    public function test_forgot_password_is_rate_limited(): void
    {
        Notification::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::FORGOT, ['email' => 'nobody@example.com'])->assertStatus(202);
        }

        $this->postJson(self::FORGOT, ['email' => 'nobody@example.com'])->assertTooManyRequests();
    }

    public function test_reset_password_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::RESET, self::payload('wrong'))->assertUnprocessable();
        }

        $this->postJson(self::RESET, self::payload('wrong'))->assertTooManyRequests();
    }

    /**
     * @param array<string, string> $override
     *
     * @return array<string, string>
     */
    private static function payload(string $token, array $override = []): array
    {
        return array_merge([
            'token' => $token,
            'email' => 'max@example.com',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ], $override);
    }
}
