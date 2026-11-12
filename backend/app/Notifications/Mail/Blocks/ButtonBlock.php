<?php

declare(strict_types=1);

namespace App\Notifications\Mail\Blocks;

use App\Notifications\Mail\MailBlock;

/**
 * Main action (outlined) with an optional neutral second action (empty `secondaryLabel` = none).
 * `msoWidth` (px) only matters for Outlook on Windows; 0 uses the template default.
 */
final readonly class ButtonBlock implements MailBlock
{
    public function __construct(
        public string $label,
        public string $url,
        public int $msoWidth,
        public string $secondaryLabel,
        public string $secondaryUrl,
    ) {}

    public function toTemplateData(): array
    {
        return ['button' => [
            'label' => $this->label,
            'url' => $this->url,
            'mso_width' => $this->msoWidth,
            'secondary' => $this->hasSecondary() ? ['label' => $this->secondaryLabel, 'url' => $this->secondaryUrl] : null,
        ]];
    }

    public function toText(): string
    {
        $lines = ["{$this->label}: {$this->url}"];

        if ($this->hasSecondary()) {
            $lines[] = "{$this->secondaryLabel}: {$this->secondaryUrl}";
        }

        return implode("\n", $lines);
    }

    private function hasSecondary(): bool
    {
        return $this->secondaryLabel !== '';
    }
}
