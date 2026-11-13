<?php

declare(strict_types=1);

namespace App\Notifications\Mail;

/**
 * One building block of a Geldos mail (`vorlagen/README.md`). Renders into the Mustache template as
 * `[type => payload]` and into the plain-text part from the same data.
 */
interface MailBlock
{
    /**
     * @return array<string, mixed>
     */
    public function toTemplateData(): array;

    public function toText(): string;
}
