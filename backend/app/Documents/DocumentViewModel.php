<?php

declare(strict_types=1);

namespace App\Documents;

/**
 * Turns template data (shape of vorlagen/pdf/beispiele/*.json) into what the dompdf template prints.
 * dompdf has no Flexbox, no percentage heights and no CSS variables, so chart geometry becomes
 * absolute pixel values and every chart value is clamped or whitelisted before it reaches a style attribute.
 */
final readonly class DocumentViewModel
{
    private const float PLOT_WIDTH = 549.0;

    private const float PLOT_HEIGHT = 150.0;

    private const float BAR_WIDTH = 10.0;

    private const float VALUE_BOX = 90.0;

    private const float X_BOX = 40.0;

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    public function build(array $data): array
    {
        $light = ($data['light'] ?? false) === true;
        $blocks = [];

        foreach ($this->entries($data['blocks'] ?? null) as $block) {
            $blocks[] = $this->block($block);
        }

        return [
            ...$data,
            'blocks' => $blocks,
            'light' => $light,
            'pal' => get_object_vars(DocumentPalette::for($light)),
        ];
    }

    /**
     * @param array<array-key, mixed> $block
     *
     * @return array<array-key, mixed>
     */
    private function block(array $block): array
    {
        $out = [];

        foreach ($block as $type => $content) {
            $out[$type] = match ($type) {
                'hero' => is_array($content) ? [...$content, 'has_side' => $this->entries($content['items'] ?? null) !== []] : $content,
                'columns' => is_array($content) ? $this->columns($content) : $content,
                'split' => is_array($content) ? $this->split($content) : $content,
                'diverging' => is_array($content) ? $this->diverging($content) : $content,
                'transfers' => is_array($content) ? $this->transfers($content) : $content,
                default => $content,
            };
        }

        return $out;
    }

    /**
     * @param array<array-key, mixed> $columns
     *
     * @return array<array-key, mixed>
     */
    private function columns(array $columns): array
    {
        $ticks = [];

        foreach ($this->entries($columns['ticks'] ?? null) as $tick) {
            $height = $this->scaled($tick['pct'] ?? null);
            $ticks[] = [
                'label' => $tick['label'] ?? '',
                'top' => $this->px(self::PLOT_HEIGHT - $height),
                'base' => ($tick['base'] ?? false) === true,
            ];
        }

        $source = $this->entries($columns['bars'] ?? null);
        $slot = $source === [] ? self::PLOT_WIDTH : self::PLOT_WIDTH / count($source);
        $bars = [];

        foreach ($source as $index => $bar) {
            $height = $this->scaled($bar['pct'] ?? null);
            $top = self::PLOT_HEIGHT - $height;
            $center = $slot * $index + $slot / 2;
            $bars[] = [
                'left' => $this->px($center - self::BAR_WIDTH / 2),
                'top' => $this->px($top),
                'height' => $this->px($height),
                'muted' => ($bar['muted'] ?? false) === true,
                'value' => $this->label($bar['value'] ?? null),
                'valueTop' => $this->px($top - 22),
                ...$this->valuePlacement($bar, $center),
                'x' => $this->label($bar['x'] ?? null),
                'xLeft' => $this->px($center - self::X_BOX / 2),
            ];
        }

        return [...$columns, 'ticks' => $ticks, 'bars' => $bars];
    }

    /**
     * @param array<array-key, mixed> $bar
     *
     * @return array{valueLeft: string, valueAlign: string}
     */
    private function valuePlacement(array $bar, float $center): array
    {
        if (($bar['start'] ?? false) === true) {
            return ['valueLeft' => $this->px($center - self::BAR_WIDTH / 2), 'valueAlign' => 'left'];
        }

        if (($bar['end'] ?? false) === true) {
            return ['valueLeft' => $this->px($center + self::BAR_WIDTH / 2 - self::VALUE_BOX), 'valueAlign' => 'right'];
        }

        return ['valueLeft' => $this->px($center - self::VALUE_BOX / 2), 'valueAlign' => 'center'];
    }

    /**
     * @param array<array-key, mixed> $split
     *
     * @return array<array-key, mixed>
     */
    private function split(array $split): array
    {
        $segments = [];

        foreach ($this->entries($split['segments'] ?? null) as $segment) {
            $segments[] = [
                ...$segment,
                'pct' => $this->percent($segment['pct'] ?? null),
                'color' => $this->color($segment['color'] ?? null),
                'show_share' => ($segment['show_share'] ?? false) === true,
            ];
        }

        return [...$split, 'segments' => $segments];
    }

    /**
     * @param array<array-key, mixed> $diverging
     *
     * @return array<array-key, mixed>
     */
    private function diverging(array $diverging): array
    {
        $rows = [];

        foreach ($this->entries($diverging['rows'] ?? null) as $row) {
            $pct = $this->clamp($this->number($row['pct'] ?? null), 0.0, 100.0);
            $rows[] = [
                ...$row,
                'pct' => $this->trim($pct),
                'rest' => $this->trim(100.0 - $pct),
                'color' => $this->color($row['color'] ?? null),
                'pos' => ($row['pos'] ?? false) === true,
                'neg' => ($row['neg'] ?? false) === true,
            ];
        }

        return [...$diverging, 'rows' => $rows];
    }

    /**
     * @param array<array-key, mixed> $transfers
     *
     * @return array<array-key, mixed>
     */
    private function transfers(array $transfers): array
    {
        $items = [];

        foreach ($this->entries($transfers['items'] ?? null) as $item) {
            $items[] = [
                ...$item,
                'from_color' => $this->color($item['from_color'] ?? null),
                'to_color' => $this->color($item['to_color'] ?? null),
                'highlight' => ($item['highlight'] ?? false) === true,
            ];
        }

        return [...$transfers, 'items' => $items];
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function entries(mixed $list): array
    {
        if (! is_array($list)) {
            return [];
        }

        $entries = [];

        foreach ($list as $entry) {
            if (is_array($entry)) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private function color(mixed $value): string
    {
        $key = is_string($value) || is_int($value) ? (string) $value : '';

        return in_array($key, DocumentPalette::CHART_KEYS, true) ? $key : 'other';
    }

    private function label(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return min($max, max($min, $value));
    }

    private function percent(mixed $value): string
    {
        return $this->trim($this->clamp($this->number($value), 0.0, 100.0));
    }

    private function scaled(mixed $pct): float
    {
        return $this->clamp($this->number($pct), 0.0, 100.0) / 100.0 * self::PLOT_HEIGHT;
    }

    private function px(float $value): string
    {
        return $this->trim($value);
    }

    private function trim(float $value): string
    {
        return mb_rtrim(mb_rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
