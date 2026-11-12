<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Mail\Blocks\CodeBlock;
use App\Notifications\Mail\Blocks\NoteBlock;
use App\Notifications\Mail\Blocks\TextBlock;
use App\Notifications\Mail\GeldosMail;
use App\Notifications\Mail\GeldosMailable;
use App\Notifications\Mail\GeldosMailRenderer;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\App;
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

    public function toMail(User $notifiable): GeldosMailable
    {
        $mail = new GeldosMail(
            subject: Lang::string('mail.two_factor_code.subject', ['code' => $this->code]),
            preheader: Lang::string('mail.two_factor_code.preheader', ['minutes' => $this->validMinutes]),
            kicker: Lang::string('mail.two_factor_code.kicker'),
            headline: Lang::string('mail.two_factor_code.headline'),
            blocks: [
                new TextBlock(Lang::string('mail.two_factor_code.greeting', ['username' => $notifiable->username])),
                new CodeBlock($this->code, Lang::string('mail.two_factor_code.caption', ['minutes' => $this->validMinutes])),
                new NoteBlock(Lang::string('mail.two_factor_code.note')),
            ],
            footerReason: Lang::string('mail.two_factor_code.reason', ['email' => $notifiable->email]),
            footerLinks: [],
        );

        return resolve(GeldosMailRenderer::class)->mailable($mail, App::getLocale(), $notifiable->email);
    }
}
