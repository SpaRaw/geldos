<?php

declare(strict_types=1);

namespace App\Notifications\Mail\Blocks;

use App\Notifications\Mail\MailBlock;

/**
 * Rows with an avatar initial or a day/month badge. `highlight` outlines a row, `positive` colours the value
 * like income in the app.
 */
final readonly class ListBlock implements MailBlock
{
    /**
     * @param list<array{title: string, value: string, initial?: string, day?: string, month?: string, meta?: string, positive?: bool, highlight?: bool}> $items
     */
    public function __construct(public array $items, public string $title) {}

    public function toTemplateData(): array
    {
        return ['list' => ['title' => $this->title, 'items' => $this->items]];
    }

    public function toText(): string
    {
        $rows = array_map(
            static fn(array $item): string => "- {$item['title']}" . (($item['meta'] ?? '') !== '' ? " ({$item['meta']})" : '') . ": {$item['value']}",
            $this->items,
        );

        return implode("\n", $this->title === '' ? $rows : [$this->title, ...$rows]);
    }
}
