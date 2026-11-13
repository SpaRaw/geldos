<?php

declare(strict_types=1);

namespace App\Notifications\Mail\Blocks;

use App\Notifications\Mail\MailBlock;
use SensitiveParameter;

/** Sign-in, confirmation or 2FA code in a framed box. */
final readonly class CodeBlock implements MailBlock
{
    public function __construct(#[SensitiveParameter] public string $value, public string $caption) {}

    public function toTemplateData(): array
    {
        return ['code' => ['value' => $this->value, 'caption' => $this->caption]];
    }

    public function toText(): string
    {
        return implode("\n", array_filter([$this->value, $this->caption], static fn(string $line): bool => $line !== ''));
    }
}
