<?php

declare(strict_types=1);

namespace App\Notifications\Mail\Blocks;

use App\Notifications\Mail\MailBlock;

/** Security or explanation hint under a fading rule. */
final readonly class NoteBlock implements MailBlock
{
    public function __construct(public string $text) {}

    public function toTemplateData(): array
    {
        return ['note' => $this->text];
    }

    public function toText(): string
    {
        return $this->text;
    }
}
