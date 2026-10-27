<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Lang;
use SensitiveParameter;

/**
 * Mail with the 6-digit second-factor code. Deliberately not queued, so the plain code never
 * lands in the jobs or failed_jobs tables.
 */
final class EmailTwoFactorCodeNotification extends Notification
{
    public function __construct(#[SensitiveParameter] public readonly string $code, public readonly int $validMinutes) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return new MailMessage()
            ->subject(Lang::string('auth.two_factor_mail.subject'))
            ->greeting(Lang::string('auth.two_factor_mail.greeting', ['username' => $notifiable->username]))
            ->line(Lang::string('auth.two_factor_mail.intro'))
            ->line($this->code)
            ->line(Lang::string('auth.two_factor_mail.expiry', ['minutes' => $this->validMinutes]))
            ->line(Lang::string('auth.two_factor_mail.outro'));
    }
}
