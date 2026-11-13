<?php

declare(strict_types=1);

namespace App\Notifications\Mail\Blocks;

use App\Notifications\Mail\MailBlock;

/**
 * Paragraph with markup. Rendered unescaped: only pass markup the server built itself, and escape every
 * user value with `e()` first.
 */
final readonly class HtmlBlock implements MailBlock
{
    public function __construct(public string $html) {}

    public function toTemplateData(): array
    {
        return ['html' => $this->html];
    }

    public function toText(): string
    {
        $withoutTags = strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], "\n", $this->html));

        return html_entity_decode($withoutTags, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
