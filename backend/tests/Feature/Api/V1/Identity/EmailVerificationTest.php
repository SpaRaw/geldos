<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\RegisterUserAction;
use App\Actions\Identity\VerifyEmailAction;
use App\Http\Controllers\Api\V1\Identity\ResendVerificationController;
use App\Http\Controllers\Api\V1\Identity\VerifyEmailController;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Requests\Api\V1\Identity\VerifyEmailRequest;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(VerifyEmailController::class)]
#[CoversClass(VerifyEmailAction::class)]
#[CoversClass(VerifyEmailRequest::class)]
#[CoversClass(ResendVerificationController::class)]
#[CoversClass(VerifyEmailNotification::class)]
#[CoversClass(RegisterUserAction::class)]
#[CoversClass(EnsureEmailIsVerified::class)]
#[CoversClass(User::class)]
final class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_sends_the_verification_mail(): void
    {
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost')->postJson('/api/v1/auth/register', [
            'username' => 'max.mustermann',
            'email' => 'max@example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ])->assertCreated();

        Notification::assertSentTo(User::query()->sole(), VerifyEmailNotification::class);
    }

    public function test_mail_contains_signed_api_link_and_localised_text(): void
    {
        $user = User::factory()->unverified()->createOne();
        $mail = new VerifyEmailNotification()->toMail($user);

        self::assertSame(Lang::string('auth.verify_email.subject'), $mail->subject);
        self::assertNotNull($mail->actionUrl);
        self::assertStringContainsString(
            '/api/v1/auth/verify-email/' . $user->id . '/' . sha1($user->email),
            $mail->actionUrl,
        );
        self::assertStringContainsString('signature=', $mail->actionUrl);
    }

    public function test_valid_link_verifies_without_a_session(): void
    {
        config()->set('app.frontend_url', 'https://app.geldos.example/');
        $user = User::factory()->unverified()->createOne();

        $this->get($this->link($user))->assertStatus(302)->assertRedirect('https://app.geldos.example/?verified=1');

        self::assertNotNull($user->refresh()->email_verified_at);
        $this->assertGuest();
    }

    public function test_already_verified_user_is_redirected_unchanged(): void
    {
        $verifiedAt = now()->subDay()->startOfSecond();
        config()->set('app.frontend_url', 'https://app.geldos.example');
        $user = User::factory()->createOne(['email_verified_at' => $verifiedAt]);

        $this->get($this->link($user))->assertRedirect('https://app.geldos.example/?verified=1');

        self::assertTrue($user->refresh()->email_verified_at?->equalTo($verifiedAt) ?? false);
    }

    public function test_tampered_signature_is_forbidden(): void
    {
        $user = User::factory()->unverified()->createOne();

        $this->getJson($this->link($user) . 'x')->assertForbidden();

        self::assertNull($user->refresh()->email_verified_at);
    }

    public function test_expired_link_is_forbidden(): void
    {
        $user = User::factory()->unverified()->createOne();
        $url = $this->link($user);

        $this->travel(61)->minutes();
        $this->getJson($url)->assertForbidden();

        self::assertNull($user->refresh()->email_verified_at);
    }

    public function test_hash_of_another_email_is_forbidden(): void
    {
        $user = User::factory()->unverified()->createOne();
        $url = URL::temporarySignedRoute(
            'api.v1.auth.verify-email',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('other@example.com')],
        );

        $this->getJson($url)->assertForbidden();

        self::assertNull($user->refresh()->email_verified_at);
    }

    public function test_unknown_user_is_forbidden(): void
    {
        $url = URL::temporarySignedRoute(
            'api.v1.auth.verify-email',
            now()->addMinutes(60),
            ['id' => 999999, 'hash' => sha1('x@example.com')],
        );

        $this->getJson($url)->assertForbidden();
    }

    public function test_resend_requires_authentication(): void
    {
        $this->postJson('/api/v1/auth/verification-notification')->assertUnauthorized();
    }

    public function test_resend_sends_mail_and_returns_202(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->createOne();

        $this->actingAs($user)->postJson('/api/v1/auth/verification-notification')->assertAccepted();

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_resend_for_verified_user_sends_nothing(): void
    {
        Notification::fake();
        $user = User::factory()->createOne();

        $this->actingAs($user)->postJson('/api/v1/auth/verification-notification')->assertAccepted();

        Notification::assertNothingSent();
    }

    public function test_resend_is_throttled_to_three_per_minute(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->createOne();

        for ($i = 0; $i < 3; ++$i) {
            $this->actingAs($user)->postJson('/api/v1/auth/verification-notification')->assertAccepted();
        }
        $this->actingAs($user)->postJson('/api/v1/auth/verification-notification')->assertTooManyRequests();
    }

    public function test_unverified_user_is_blocked_from_app_routes(): void
    {
        $user = User::factory()->unverified()->createOne();

        $this->actingAs($user)->getJson('/api/v1/accounts')->assertForbidden();
        $this->actingAs($user)->getJson('/api/v1/friend-link')->assertForbidden();
        $this->actingAs($user)->postJson('/api/v1/accounts', ['name' => 'X'])->assertForbidden();
        $this->actingAs($user)->deleteJson('/api/v1/profile/avatar')->assertForbidden();
        $this->actingAs($user)->getJson("/api/v1/users/{$user->id}/avatar")->assertForbidden();
    }

    public function test_unverified_user_gets_403_json_without_accept_header(): void
    {
        $user = User::factory()->unverified()->createOne();

        $response = $this->actingAs($user)->get('/api/v1/accounts');

        $response->assertForbidden()->assertJson(['message' => __('errors.email_unverified')]);
    }

    public function test_unauthenticated_request_to_verified_route_is_unauthorized(): void
    {
        $this->getJson('/api/v1/accounts')->assertUnauthorized();
    }

    public function test_unverified_user_keeps_access_to_user_and_logout(): void
    {
        $user = User::factory()->unverified()->createOne();

        $this->actingAs($user)->getJson('/api/v1/user')->assertOk();
        $this->actingAs($user)->postJson('/api/v1/auth/logout')->assertNoContent();
    }

    public function test_verified_user_reaches_app_routes(): void
    {
        $this->actingAs(User::factory()->createOne())->getJson('/api/v1/accounts')->assertOk();
    }

    private function link(User $user): string
    {
        return URL::temporarySignedRoute(
            'api.v1.auth.verify-email',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );
    }
}
