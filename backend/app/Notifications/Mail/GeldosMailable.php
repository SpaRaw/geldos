<?php

declare(strict_types=1);

namespace App\Notifications\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Email;

/** Multipart/alternative mail with ready-made HTML and text parts. */
final class GeldosMailable extends Mailable
{
    public function __construct(private readonly string $subjectLine, string $html, string $text)
    {
        $this->html($html);
        $this->withSymfonyMessage(static function (Email $message) use ($text): void {
            $message->text($text);
        });
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }
}
