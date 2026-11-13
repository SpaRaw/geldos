<?php

declare(strict_types=1);

namespace App\Notifications\Mail\Blocks;

use App\Notifications\Mail\MailBlock;

/** Plain paragraph. The value is escaped. */
final readonly class TextBlock implements MailBlock
{
    public function __construct(public string $text) {}

    public function toTemplateData(): array
    {
        return ['text' => $this->text];
    }

    public function toText(): string
    {
        return $this->text;
    }
}
