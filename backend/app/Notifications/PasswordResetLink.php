<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;

/**
 * Builds the password reset URL (an SPA route) and mail text for Laravel's ResetPassword notification.
 * Registered through `ResetPassword::createUrlUsing()` and `toMailUsing()` in the AppServiceProvider.
 */
final class PasswordResetLink
{
    public static function url(mixed $notifiable, string $token): string
    {
        $user = self::resetable($notifiable);

        return mb_rtrim(config()->string('app.frontend_url'), '/') . '/reset-password?' . http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]);
    }

    public static function mail(mixed $notifiable, string $token): MailMessage
    {
        return new MailMessage()
            ->subject(trans()->string('auth.reset_mail.subject'))
            ->greeting(trans()->string('auth.reset_mail.greeting'))
            ->line(trans()->string('auth.reset_mail.intro'))
            ->action(trans()->string('auth.reset_mail.action'), self::url($notifiable, $token))
            ->line(trans()->string('auth.reset_mail.expiry', ['count' => config()->integer('auth.passwords.users.expire')]))
            ->line(trans()->string('auth.reset_mail.ignore'));
    }

    private static function resetable(mixed $notifiable): CanResetPassword
    {
        return $notifiable instanceof CanResetPassword
            ? $notifiable
            : throw new InvalidArgumentException('Notifiable must implement CanResetPassword.');
    }
}
