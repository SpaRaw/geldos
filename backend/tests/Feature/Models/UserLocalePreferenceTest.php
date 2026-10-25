<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Domain\Identity\Locale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Mime\Email;
use Tests\Support\LocaleProbeMail;
use Tests\TestCase;

#[CoversClass(User::class)]
final class UserLocalePreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_prefers_the_stored_locale(): void
    {
        $german = User::factory()->createOne(['locale' => Locale::De]);
        $english = User::factory()->createOne(['locale' => Locale::En]);

        self::assertSame('de', $german->preferredLocale());
        self::assertSame('en', $english->preferredLocale());
    }

    public function test_a_user_without_explicit_locale_prefers_german(): void
    {
        self::assertSame('de', new User()->preferredLocale());
    }

    public function test_mails_to_a_user_use_the_users_locale(): void
    {
        Mail::fake();
        $user = User::factory()->createOne(['locale' => Locale::En]);

        Mail::to($user)->send(new LocaleProbeMail());

        Mail::assertSent(LocaleProbeMail::class, static fn(LocaleProbeMail $mail): bool => $mail->locale === 'en');
    }

    public function test_mails_render_in_the_users_locale(): void
    {
        $this->app->setLocale('fr');
        $german = User::factory()->createOne(['locale' => Locale::De]);
        $english = User::factory()->createOne(['locale' => Locale::En]);

        self::assertStringContainsString('Sprache', $this->renderedBody($german));
        self::assertStringContainsString('language', $this->renderedBody($english));
    }

    public function test_notifications_use_the_users_locale(): void
    {
        NotificationFacade::fake();
        $user = User::factory()->createOne(['locale' => Locale::En]);
        $notification = new class extends Notification {
            /**
             * @return list<string>
             */
            public function via(): array
            {
                return ['mail'];
            }
        };

        $user->notify($notification);

        NotificationFacade::assertSentTo(
            $user,
            $notification::class,
            static fn(Notification $sent, array $channels, object $notifiable, ?string $locale): bool => $locale === 'en',
        );
    }

    private function renderedBody(User $recipient): string
    {
        $sent = Mail::to($recipient)->send(new LocaleProbeMail());
        self::assertInstanceOf(SentMessage::class, $sent);
        $message = $sent->getOriginalMessage();
        self::assertInstanceOf(Email::class, $message);

        return (string) $message->getHtmlBody();
    }
}
