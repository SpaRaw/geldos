<?php

declare(strict_types=1);

namespace App\Notifications\Mail\Blocks;

use App\Notifications\Mail\MailBlock;

/** Labelled progress bars (savings goals). `pct` is 0-100. */
final readonly class ProgressBlock implements MailBlock
{
    /**
     * @param list<array{label: string, value: string, pct: int, meta?: string}> $items
     */
    public function __construct(public array $items, public string $title) {}

    public function toTemplateData(): array
    {
        return ['progress' => ['title' => $this->title, 'items' => $this->items]];
    }

    public function toText(): string
    {
        $rows = array_map(
            static fn(array $item): string => "- {$item['label']}: {$item['value']} ({$item['pct']} %)" . (($item['meta'] ?? '') !== '' ? " {$item['meta']}" : ''),
            $this->items,
        );

        return implode("\n", $this->title === '' ? $rows : [$this->title, ...$rows]);
    }
}
