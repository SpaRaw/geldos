<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Support\Facades\Lang;

/**
 * Mailable whose body is a translation, so tests can see which locale it was rendered with.
 */
final class LocaleProbeMail extends Mailable
{
    public function content(): Content
    {
        return new Content(htmlString: Lang::string('validation.attributes.locale'));
    }
}
