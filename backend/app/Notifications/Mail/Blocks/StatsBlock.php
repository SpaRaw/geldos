<?php

declare(strict_types=1);

namespace App\Notifications\Mail\Blocks;

use App\Notifications\Mail\MailBlock;

/** Two or three figures side by side. */
final readonly class StatsBlock implements MailBlock
{
    /**
     * @param list<array{label: string, value: string, caption?: string}> $items
     */
    public function __construct(public array $items) {}

    public function toTemplateData(): array
    {
        return ['stats' => ['items' => $this->items]];
    }

    public function toText(): string
    {
        return implode("\n", array_map(
            static fn(array $item): string => "{$item['label']}: {$item['value']}" . (($item['caption'] ?? '') !== '' ? " ({$item['caption']})" : ''),
            $this->items,
        ));
    }
}
