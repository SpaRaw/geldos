<?php

declare(strict_types=1);

namespace App\Documents;

/**
 * Nocturne colors of the PDF document (vorlagen/README.md, "Farben"). dompdf has no CSS variables,
 * so the template receives the resolved values.
 */
final readonly class DocumentPalette
{
    public const array CHART_KEYS = ['1', '2', '3', '4', '5', '6', 'other'];

    public function __construct(
        public string $page,
        public string $card,
        public string $edge,
        public string $grid,
        public string $axis,
        public string $ink,
        public string $ink2,
        public string $ink3,
        public string $accent,
        public string $accentInk,
        public string $lit,
        public string $mark,
        public string $c1,
        public string $c2,
        public string $c3,
        public string $c4,
        public string $c5,
        public string $c6,
        public string $cother,
        public string $onFill,
        public string $onC4,
    ) {}

    public static function for(bool $light): self
    {
        return $light ? self::light() : self::dark();
    }

    private static function dark(): self
    {
        return new self(
            page: '#161826',
            card: '#232532',
            edge: '#3f424d',
            grid: '#34364a',
            axis: '#75798c',
            ink: '#e9e9ed',
            ink2: '#b2b6ca',
            ink3: '#9397ab',
            accent: '#9184d9',
            accentInk: '#d2cefd',
            lit: '#2b2741',
            mark: '#232532',
            c1: '#9184d9',
            c2: '#d95926',
            c3: '#199e70',
            c4: '#c98500',
            c5: '#d55181',
            c6: '#3987e5',
            cother: '#75798c',
            onFill: '#ffffff',
            onC4: '#ffffff',
        );
    }

    private static function light(): self
    {
        return new self(
            page: '#fcfcfe',
            card: '#f3f5fe',
            edge: '#e4e7f5',
            grid: '#dfe2f0',
            axis: '#9397ab',
            ink: '#161826',
            ink2: '#3f424d',
            ink3: '#595d6c',
            accent: '#6250d6',
            accentInk: '#5d5294',
            lit: '#e7e5fe',
            mark: '#161826',
            c1: '#6250d6',
            c2: '#eb6834',
            c3: '#1baf7a',
            c4: '#eda100',
            c5: '#e87ba4',
            c6: '#2a78d6',
            cother: '#9397ab',
            onFill: '#ffffff',
            onC4: '#161826',
        );
    }
}
