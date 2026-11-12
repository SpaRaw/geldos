<?php

declare(strict_types=1);

namespace App\Notifications\Mail\Blocks;

use App\Notifications\Mail\MailBlock;

/** Highlighted amount. The caller formats the value (e.g. "− 690,00 €"); `pct` (1-100) adds a bar, 0 hides it. An empty `caption` is left out. */
final readonly class AmountBlock implements MailBlock
{
    public function __construct(
        public string $label,
        public string $value,
        public string $caption,
        public int $pct,
    ) {}

    public function toTemplateData(): array
    {
        return ['amount' => [
            'label' => $this->label,
            'value' => $this->value,
            'caption' => $this->caption,
            'pct' => $this->pct,
        ]];
    }

    public function toText(): string
    {
        return implode("\n", array_filter(["{$this->label}: {$this->value}", $this->caption], static fn(string $line): bool => $line !== ''));
    }
}
