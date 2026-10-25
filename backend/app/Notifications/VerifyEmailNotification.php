<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\URL;

/**
 * Verification mail whose link is the signed, session-less API route (it may be opened on another device).
 */
final class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const int LINK_LIFETIME_MINUTES = 60;

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute(
            'api.v1.auth.verify-email',
            now()->addMinutes(self::LINK_LIFETIME_MINUTES),
            ['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->getEmailForVerification())],
        );

        return new MailMessage()
            ->subject(Lang::string('auth.verify_email.subject'))
            ->greeting(Lang::string('auth.verify_email.greeting', ['username' => $notifiable->username]))
            ->line(Lang::string('auth.verify_email.intro'))
            ->action(Lang::string('auth.verify_email.action'), $url)
            ->line(Lang::string('auth.verify_email.expiry', ['minutes' => self::LINK_LIFETIME_MINUTES]))
            ->line(Lang::string('auth.verify_email.outro'));
    }
}
