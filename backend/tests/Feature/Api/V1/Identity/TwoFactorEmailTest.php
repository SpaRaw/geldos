<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\ChallengeTwoFactorAction;
use App\Actions\Identity\EmailTwoFactorCode;
use App\Actions\Identity\EnableEmailTwoFactorAction;
use App\Actions\Identity\LoginAction;
use App\Actions\Identity\ResendTwoFactorCodeAction;
use App\Actions\Identity\TwoFactorAttemptLimit;
use App\Domain\Identity\Locale;
use App\Domain\Identity\TwoFactorMethod;
use App\Http\Controllers\Api\V1\Identity\EnableEmailTwoFactorController;
use App\Http\Controllers\Api\V1\Identity\LoginController;
use App\Http\Controllers\Api\V1\Identity\ResendTwoFactorCodeController;
use App\Models\User;
use App\Notifications\EmailTwoFactorCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\Support\SendsSpaRequests;
use Tests\TestCase;

#[CoversClass(EnableEmailTwoFactorController::class)]
#[CoversClass(ResendTwoFactorCodeController::class)]
#[CoversClass(LoginController::class)]
#[CoversClass(EnableEmailTwoFactorAction::class)]
#[CoversClass(ResendTwoFactorCodeAction::class)]
#[CoversClass(ChallengeTwoFactorAction::class)]
#[CoversClass(LoginAction::class)]
#[CoversClass(EmailTwoFactorCode::class)]
#[CoversClass(EmailTwoFactorCodeNotification::class)]
final class TwoFactorEmailTest extends TestCase
{
    use RefreshDatabase;
    use SendsSpaRequests;

    private const string PASSWORD = 'correct-horse-battery';

    private const string NOW = '2026-10-25 12:00:10';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->sendRequestsFromSpa();
        $this->travelTo(self::NOW);
        Notification::fake();
    }

    public function test_enabling_stores_the_email_method_and_needs_no_confirmation(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);

        $this->actingAs($user)->postJson('/api/v1/two-factor/email', ['password' => self::PASSWORD])->assertNoContent();

        $fresh = $user->fresh();
        self::assertNotNull($fresh);
        self::assertSame(TwoFactorMethod::Email, $fresh->two_factor_method);
        self::assertTrue($fresh->hasTwoFactorEnabled());
        self::assertNull($fresh->two_factor_secret);
    }

    public function test_enabling_with_an_unverified_email_is_rejected(): void
    {
        $user = User::factory()->unverified()->createOne(['password' => self::PASSWORD]);

        $this->actingAs($user)
            ->postJson('/api/v1/two-factor/email', ['password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        self::assertNull($user->fresh()?->two_factor_method);
    }

    public function test_enabling_needs_the_right_password_a_session_and_an_inactive_two_factor(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);

        $this->postJson('/api/v1/two-factor/email', ['password' => self::PASSWORD])->assertUnauthorized();
        $this->actingAs($user)
            ->postJson('/api/v1/two-factor/email', ['password' => 'nope-nope-nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        self::assertNull($user->fresh()?->two_factor_method);

        $this->actingAs($user)->postJson('/api/v1/two-factor/email', ['password' => self::PASSWORD])->assertNoContent();
        $this->actingAs($user)
            ->postJson('/api/v1/two-factor/email', ['password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_login_sends_a_six_digit_code_and_asks_for_it(): void
    {
        $user = $this->userWithEmailTwoFactor();

        $this->login($user)->assertOk()->assertExactJson(['two_factor' => 'email']);

        $this->assertGuest();
        self::assertMatchesRegularExpression('/^\d{6}$/D', $this->sentCode($user));
    }

    public function test_the_code_is_stored_hashed_with_a_ten_minute_expiry(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $code = $this->sentCode($user);

        $stored = DB::table('users')->where('id', $user->id)->first();
        self::assertNotNull($stored);
        self::assertIsString($stored->two_factor_email_code_hash);
        self::assertStringNotContainsString($code, $stored->two_factor_email_code_hash);
        self::assertSame(now()->addMinutes(10)->toDateTimeString(), $stored->two_factor_email_code_expires_at);
        self::assertSame(0, $stored->two_factor_email_code_attempts);
        self::assertArrayNotHasKey('two_factor_email_code_hash', $user->fresh()?->toArray() ?? []);
    }

    public function test_the_mail_is_sent_under_the_locale_of_the_user(): void
    {
        $message = $this->sentMailFor(Locale::De);
        $code = $this->codeIn($message->getSubject() ?? '');

        self::assertSame("Dein Geldos-Code: {$code}", $message->getSubject());
        self::assertStringContainsString('<html lang="de"', $this->htmlOf($message));
        self::assertStringContainsString($code, $this->htmlOf($message));
        self::assertStringContainsString('Dein Anmeldecode', $this->htmlOf($message));
    }

    public function test_an_english_user_gets_the_english_mail(): void
    {
        $message = $this->sentMailFor(Locale::En);
        $code = $this->codeIn($message->getSubject() ?? '');

        self::assertSame("Your Geldos code: {$code}", $message->getSubject());
        self::assertStringContainsString('<html lang="en"', $this->htmlOf($message));
        self::assertStringContainsString('Your login code', $this->htmlOf($message));
    }

    public function test_the_text_part_carries_the_code_without_markup(): void
    {
        $message = $this->sentMailFor(Locale::De);
        $code = $this->codeIn($message->getSubject() ?? '');
        $text = $message->getTextBody();

        self::assertIsString($text);
        self::assertStringContainsString($code, $text);
        self::assertSame($text, strip_tags($text));
    }

    public function test_the_mail_loads_no_external_font_and_links_the_app(): void
    {
        $html = $this->htmlOf($this->sentMailFor(Locale::De));

        self::assertStringNotContainsString('fonts.googleapis.com', $html);
        self::assertStringContainsString('/fonts/inter/inter-latin-wght-normal.woff2', $html);
        self::assertStringContainsString('href="http://app.geldos.test"', $html);
        self::assertStringNotContainsString('[Anschrift einfügen]', $html);
    }

    public function test_markup_in_the_username_is_escaped(): void
    {
        $message = $this->sentMailFor(Locale::De, '<script>alert(1)</script>');
        $html = $this->htmlOf($message);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_the_correct_code_logs_in_once(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $code = $this->sentCode($user);

        $this->challenge($code)->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_used_code_is_deleted(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $this->challenge($this->sentCode($user))->assertNoContent();

        $fresh = $user->fresh();
        self::assertNotNull($fresh);
        self::assertNull($fresh->two_factor_email_code_hash);
    }

    public function test_a_wrong_code_is_rejected_and_counts_a_try(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $code = $this->sentCode($user);

        $this->challenge($this->otherCode($code))->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->assertGuest();
        self::assertSame(1, $user->fresh()?->two_factor_email_code_attempts);
    }

    public function test_an_expired_code_is_rejected(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $code = $this->sentCode($user);

        // The pending login (5 min) is still alive; only the code itself is past its 10 minutes.
        $user->two_factor_email_code_expires_at = now()->subSecond();
        $user->save();

        $this->challenge($code)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertGuest();
    }

    public function test_the_sixth_try_fails_even_with_the_correct_code(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $code = $this->sentCode($user);
        $wrong = $this->otherCode($code);

        for ($try = 0; $try < 5; $try++) {
            $this->challenge($wrong)->assertUnprocessable();
        }

        // Past the route throttle (5 a minute), so the try limit itself answers.
        $this->travel(61)->seconds();
        $this->challenge($code)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertGuest();
    }

    public function test_used_up_tries_block_the_correct_code_of_a_still_pending_login(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $code = $this->sentCode($user);
        $user->two_factor_email_code_attempts = 5;
        $user->save();

        $this->challenge($code)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertGuest();
    }

    public function test_consume_refuses_the_correct_code_once_five_tries_are_used_up(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $code = $this->sentCode($user);
        $user->two_factor_email_code_attempts = EmailTwoFactorCode::MAX_TRIES;
        $user->save();
        // Rule out the per-user lock as the reason for the refusal.
        $this->app->make(TwoFactorAttemptLimit::class)->clear($user->id);

        self::assertFalse($this->app->make(EmailTwoFactorCode::class)->consume($user, $code));
        self::assertNotNull($user->refresh()->two_factor_email_code_hash);
        self::assertSame(EmailTwoFactorCode::MAX_TRIES, $user->two_factor_email_code_attempts);
    }

    public function test_resend_sends_a_new_code_and_the_old_one_stops_working(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $old = $this->sentCode($user);
        Notification::fake();

        $this->postJson('/api/v1/auth/two-factor-challenge/resend')->assertNoContent();
        $new = $this->sentCode($user);

        $this->challenge($old === $new ? $this->otherCode($old) : $old)->assertUnprocessable();
        $this->challenge($new)->assertNoContent();
        $this->assertAuthenticatedAs($user);
    }

    public function test_resend_resets_the_tries_of_the_new_code(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $this->challenge($this->otherCode($this->sentCode($user)))->assertUnprocessable();
        self::assertSame(1, $user->fresh()?->two_factor_email_code_attempts);

        $this->postJson('/api/v1/auth/two-factor-challenge/resend')->assertNoContent();

        self::assertSame(0, $user->refresh()->two_factor_email_code_attempts);
    }

    public function test_resend_is_throttled_to_one_a_minute(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);

        $this->postJson('/api/v1/auth/two-factor-challenge/resend')->assertNoContent();
        $this->postJson('/api/v1/auth/two-factor-challenge/resend')->assertTooManyRequests();

        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/two-factor-challenge/resend')->assertNoContent();
    }

    public function test_resend_without_a_pending_login_is_rejected_and_sends_nothing(): void
    {
        $this->postJson('/api/v1/auth/two-factor-challenge/resend')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        Notification::assertNothingSent();
    }

    public function test_resend_for_a_totp_login_is_rejected_and_sends_nothing(): void
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);
        $user->two_factor_method = TwoFactorMethod::Totp;
        $user->two_factor_secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
        $user->two_factor_confirmed_at = now();
        $user->save();
        $this->login($user)->assertOk()->assertExactJson(['two_factor' => 'totp']);

        $this->postJson('/api/v1/auth/two-factor-challenge/resend')->assertUnprocessable();

        Notification::assertNothingSent();
    }

    public function test_resend_is_refused_while_the_user_is_locked(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $wrong = $this->otherCode($this->sentCode($user));

        for ($try = 0; $try < 5; $try++) {
            $this->challenge($wrong);
        }
        $this->login($user);
        Notification::fake();

        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/two-factor-challenge/resend')->assertTooManyRequests();
        Notification::assertNothingSent();
    }

    public function test_the_code_is_never_logged(): void
    {
        $messages = [];
        Log::listen(static function (MessageLogged $event) use (&$messages): void {
            $messages[] = $event->message . var_export($event->context, true);
        });
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $code = $this->sentCode($user);
        $this->challenge($this->otherCode($code));
        $this->postJson('/api/v1/auth/two-factor-challenge/resend');

        self::assertStringNotContainsString($code, implode("\n", $messages));
    }

    public function test_disabling_clears_the_email_code(): void
    {
        $user = $this->userWithEmailTwoFactor();
        $this->login($user);
        $this->app->make('auth')->forgetGuards();

        $this->actingAs($user)->deleteJson('/api/v1/two-factor', ['password' => self::PASSWORD])->assertNoContent();

        $fresh = $user->fresh();
        self::assertNotNull($fresh);
        self::assertNull($fresh->two_factor_email_code_hash);
        self::assertNull($fresh->two_factor_email_code_expires_at);
        self::assertSame(0, $fresh->two_factor_email_code_attempts);
    }

    public function test_the_messages_exist_in_both_languages(): void
    {
        $translator = $this->app->make('translator');

        foreach (['en', 'de'] as $locale) {
            foreach (['two_factor_email_unverified'] as $key) {
                self::assertTrue($translator->has("auth.{$key}", $locale, false), "{$locale} {$key}");
            }
        }
    }

    private function sentMailFor(Locale $locale, string $username = 'corgi'): Email
    {
        // Real notification channel with the array mailer, no faked locale.
        $this->app->forgetInstance(ChannelManager::class);
        $user = $this->userWithEmailTwoFactor();
        $user->locale = $locale;
        $user->username = $username;
        $user->save();

        $this->login($user)->assertOk();

        $transport = $this->app->make('mailer')->getSymfonyTransport();
        self::assertInstanceOf(ArrayTransport::class, $transport);
        $sent = $transport->messages()->last();
        self::assertInstanceOf(SentMessage::class, $sent);
        $message = $sent->getOriginalMessage();
        self::assertInstanceOf(Email::class, $message);

        return $message;
    }

    private function htmlOf(Email $message): string
    {
        $html = $message->getHtmlBody();
        self::assertIsString($html);

        return $html;
    }

    private function codeIn(string $subject): string
    {
        self::assertSame(1, preg_match('/\b(\d{6})\b/', $subject, $matches));

        return $matches[1];
    }

    private function userWithEmailTwoFactor(): User
    {
        $user = User::factory()->createOne(['password' => self::PASSWORD]);
        $user->two_factor_method = TwoFactorMethod::Email;
        $user->two_factor_confirmed_at = now();
        $user->save();

        return $user;
    }

    private function sentCode(User $user): string
    {
        $codes = Notification::sent($user, EmailTwoFactorCodeNotification::class);
        $last = $codes->last();
        self::assertInstanceOf(EmailTwoFactorCodeNotification::class, $last);

        return $last->code;
    }

    private function otherCode(string $code): string
    {
        return $code === '000000' ? '000001' : '000000';
    }

    /**
     * @return TestResponse<Response>
     */
    private function login(User $user): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function challenge(string $code): TestResponse
    {
        return $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code]);
    }
}
