<?php

declare(strict_types=1);

namespace Tests\Unit\Documents\Charts;

use App\Documents\Charts\Balance;
use App\Documents\Charts\ChartLimits;
use App\Documents\Charts\ColumnsBuilder;
use App\Documents\Charts\DivergingBuilder;
use App\Documents\Charts\PersonColors;
use App\Documents\Charts\SplitBuilder;
use App\Documents\Charts\SplitPart;
use App\Documents\Formatting\AmountFormatter;
use App\Documents\Formatting\PercentFormatter;
use App\Domain\Identity\Locale;
use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SplitBuilder::class)]
#[CoversClass(SplitPart::class)]
#[CoversClass(DivergingBuilder::class)]
#[CoversClass(Balance::class)]
#[CoversClass(ColumnsBuilder::class)]
#[CoversClass(PersonColors::class)]
#[CoversClass(ChartLimits::class)]
final class ChartBuildersTest extends TestCase
{
    private const string EXAMPLES = __DIR__ . '/../../../../../vorlagen/pdf/beispiele';

    public function test_split_matches_the_account_overview_example(): void
    {
        $segments = $this->splitBuilder()->byRank([
            new SplitPart('s', 'Sparen', 15000),
            new SplitPart('w', 'Wohnen', 69000),
            new SplitPart('h', 'Haushalt', 24900),
            new SplitPart('l', 'Lebensmittel', 13900),
            new SplitPart('m', 'Mobilität', 14400),
            new SplitPart('sp', 'Sport', 3000),
            new SplitPart('a', 'Abos', 2289),
        ], Locale::De, 'Sonstiges');

        $expected = $this->entries($this->block('kontouebersicht', 'split'), 'segments');
        $expected[5]['sub'] = 'Sport, Abos';

        self::assertSame($this->normalize($expected), $this->normalize($segments));
    }

    public function test_split_merges_more_than_six_parts_into_other(): void
    {
        $parts = [];

        foreach (range(1, 8) as $n) {
            $parts[] = new SplitPart('c' . $n, 'Cat' . $n, $n * 1000);
        }

        $segments = $this->splitBuilder()->byRank($parts, Locale::En, 'Other');

        self::assertCount(6, $segments);
        self::assertSame(['1', '2', '3', '4', '5', 'other'], array_column($segments, 'color'));
        self::assertSame(['Cat8', 'Cat7', 'Cat6', 'Cat5', 'Cat4', 'Other'], array_column($segments, 'label'));
        self::assertSame(['Cat3, Cat2, Cat1'], array_column($segments, 'sub'));
        self::assertSame(['€60.00'], array_slice(array_column($segments, 'value'), 5));
        self::assertEqualsWithDelta(100.0, array_sum(array_column($segments, 'pct')), 0.02);
    }

    public function test_split_keeps_six_parts_without_merging(): void
    {
        $parts = array_map(static fn(int $n): SplitPart => new SplitPart('c' . $n, 'Cat' . $n, $n * 1000), range(1, 6));

        $segments = $this->splitBuilder()->byRank($parts, Locale::De, 'Sonstiges');

        self::assertSame(['1', '2', '3', '4', '5', '6'], array_column($segments, 'color'));
        self::assertSame([], array_column($segments, 'sub'));
    }

    public function test_split_drops_zero_and_negative_parts(): void
    {
        $segments = $this->splitBuilder()->byRank([
            new SplitPart('a', 'A', 1000),
            new SplitPart('z', 'Zero', 0),
            new SplitPart('n', 'Negative', -500),
        ], Locale::De, 'Sonstiges');

        self::assertSame(['A'], array_column($segments, 'label'));
        self::assertSame([100.0], array_column($segments, 'pct'));
    }

    public function test_split_without_positive_parts_is_empty(): void
    {
        self::assertSame([], $this->splitBuilder()->byRank([new SplitPart('z', 'Zero', 0)], Locale::De, 'Sonstiges'));
    }

    public function test_split_shows_share_from_eight_percent(): void
    {
        $segments = $this->splitBuilder()->byRank([
            new SplitPart('a', 'Exactly eight', 8),
            new SplitPart('b', 'Just under', 7),
            new SplitPart('c', 'Rest', 85),
        ], Locale::De, 'Sonstiges');

        self::assertSame(
            ['Rest' => true, 'Exactly eight' => true, 'Just under' => false],
            array_column($segments, 'show_share', 'label'),
        );
    }

    public function test_split_by_person_uses_the_document_colors(): void
    {
        $colors = PersonColors::assign(['corgi', 'minla', 'paul']);
        $segments = $this->splitBuilder()->byPerson([
            new SplitPart('corgi', 'Corgi', 14040),
            new SplitPart('paul', 'Paul', 64000),
        ], Locale::De, 'Sonstiges', $colors);

        self::assertSame(['3', '1'], array_column($segments, 'color'));
    }

    public function test_split_by_person_merges_the_rest_into_other(): void
    {
        $keys = range(1, 7);
        $colors = PersonColors::assign(array_map(strval(...), $keys));
        $parts = array_map(static fn(int $n): SplitPart => new SplitPart((string) $n, 'P' . $n, $n * 100), $keys);

        $segments = $this->splitBuilder()->byPerson($parts, Locale::De, 'Sonstiges', $colors);

        self::assertSame(['other', '6', '5', '4', '3', 'other'], array_column($segments, 'color'), 'colors follow the person, not the rank');
    }

    public function test_diverging_matches_the_group_example(): void
    {
        $colors = PersonColors::assign(['corgi', 'minla', 'paul', 'jule']);
        $rows = new DivergingBuilder(new AmountFormatter())->build([
            new Balance('Paul', 43550, $colors->for('paul')),
            new Balance('Corgi (du)', -8223, $colors->for('corgi')),
            new Balance('Jule', -13064, $colors->for('jule')),
            new Balance('Minla', -22263, $colors->for('minla')),
        ], Locale::De);

        $expected = [];

        foreach ($this->entries($this->block('gruppenabrechnung', 'diverging'), 'rows') as $row) {
            unset($row['word']);
            $expected[] = $row;
        }

        $expected[2]['pct'] = 30.0;

        self::assertSame($this->normalize($expected), $this->normalize($rows));
    }

    public function test_diverging_scales_to_largest_and_handles_zero(): void
    {
        $builder = new DivergingBuilder(new AmountFormatter());

        $rows = $builder->build([new Balance('A', -200, '1'), new Balance('B', 100, '2'), new Balance('C', 0, '3')], Locale::En);

        self::assertSame([100.0, 50.0, 0.0], array_column($rows, 'pct'));
        self::assertSame([false, true, false], array_column($rows, 'pos'));
        self::assertSame([true, false, false], array_column($rows, 'neg'));
        self::assertSame(['€2.00', '€1.00', '€0.00'], array_column($rows, 'value'));
        self::assertSame([0.0], array_column($builder->build([new Balance('A', 0, '1')], Locale::En), 'pct'));
        self::assertSame([], $builder->build([], Locale::En));
    }

    public function test_columns_ticks_and_bars_match_the_account_overview_example(): void
    {
        $example = $this->block('kontouebersicht', 'columns');
        $values = [];

        foreach ($this->entries($example, 'bars') as $index => $bar) {
            $pct = $bar['pct'] ?? null;
            self::assertTrue(is_int($pct) || is_float($pct));
            $values[] = match ($index) {
                0 => 297901,
                30 => 224412,
                default => (int) round($pct * 3000),
            };
        }

        $columns = $this->columnsBuilder()->build($values, [0 => '1.', 7 => '8.', 14 => '15.', 21 => '22.', 30 => '31.'], Locale::De);

        self::assertSame(
            [['0 €', 0.0, true], ['1.000 €', 33.33, false], ['2.000 €', 66.67, false], ['3.000 €', 100.0, false]],
            array_map(static fn(array $tick): array => [str_replace("\u{00A0}", ' ', $tick['label']), $tick['pct'], $tick['base']], $columns['ticks']),
        );
        self::assertSame($this->normalize(array_column($this->entries($example, 'bars'), 'pct')), $this->normalize(array_column($columns['bars'], 'pct')));
        self::assertSame([0 => '1.', 7 => '8.', 14 => '15.', 21 => '22.', 30 => '31.'], $this->present($columns['bars'], 'x'));
        self::assertSame([0 => "2.979,01\u{00A0}€", 30 => "2.244,12\u{00A0}€"], $this->present($columns['bars'], 'value'));
        self::assertSame([0 => true], $this->present($columns['bars'], 'start'));
        self::assertSame([30 => true], $this->present($columns['bars'], 'end'));
    }

    public function test_columns_put_value_on_peak_and_last_bar_only(): void
    {
        $columns = $this->columnsBuilder()->build([1000, 5000, 2000, 3000], [], Locale::En);

        self::assertSame([1 => '€50.00', 3 => '€30.00'], $this->present($columns['bars'], 'value'));
        self::assertSame([0 => true], $this->present($columns['bars'], 'start'));
        self::assertSame([3 => true], $this->present($columns['bars'], 'end'));
    }

    public function test_columns_with_negative_values_put_base_at_the_zero_line(): void
    {
        $columns = $this->columnsBuilder()->build([-20000, 10000, 30000], [], Locale::En);

        self::assertSame(
            [["\u{2212}€200", 0.0, false], ['€0', 33.33, true], ['€200', 66.67, false], ['€400', 100.0, false]],
            array_map(static fn(array $tick): array => [$tick['label'], $tick['pct'], $tick['base']], $columns['ticks']),
        );
        self::assertSame([0.0, 50.0, 83.33], array_column($columns['bars'], 'pct'));
    }

    public function test_columns_with_only_negative_values_end_the_axis_at_zero(): void
    {
        $columns = $this->columnsBuilder()->build([-10000, -30000], [], Locale::En);

        self::assertSame(['€0'], array_column(array_filter($columns['ticks'], static fn(array $tick): bool => $tick['base']), 'label'));
        self::assertSame([100.0], array_column(array_filter($columns['ticks'], static fn(array $tick): bool => $tick['base']), 'pct'));
    }

    public function test_columns_with_all_zero_values_and_no_values(): void
    {
        $zero = $this->columnsBuilder()->build([0, 0], [], Locale::En);

        self::assertSame([0.0, 0.0], array_column($zero['bars'], 'pct'));
        self::assertSame(['€0', '€1'], array_column($zero['ticks'], 'label'));
        self::assertSame(['ticks' => [], 'bars' => []], $this->columnsBuilder()->build([], [], Locale::En));
    }

    public function test_single_bar_is_start_without_end(): void
    {
        $bars = $this->columnsBuilder()->build([500], [], Locale::En)['bars'];

        self::assertSame([0 => true], $this->present($bars, 'start'));
        self::assertSame([], $this->present($bars, 'end'));
    }

    public function test_person_colors_are_stable_ordered_and_capped(): void
    {
        $colors = PersonColors::assign(['a', 'b', 'a', 'c', 'd', 'e', 'f', 'g']);

        self::assertSame(['1', '2', '3', '4', '5', '6', 'other'], array_map($colors->for(...), ['a', 'b', 'c', 'd', 'e', 'f', 'g']));
        self::assertSame('1', $colors->for('a'));
        self::assertSame('other', $colors->for('unknown'));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function extremes(): array
    {
        return [
            'int max' => [PHP_INT_MAX],
            'int min' => [PHP_INT_MIN],
            'just above limit' => [ChartLimits::MAX_CENTS + 1],
            'just below negative limit' => [-ChartLimits::MAX_CENTS - 1],
        ];
    }

    #[DataProvider('extremes')]
    public function test_split_rejects_extreme_amounts(int $cents): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->splitBuilder()->byRank([new SplitPart('a', 'A', $cents), new SplitPart('b', 'B', 1)], Locale::De, 'Sonstiges');
    }

    #[DataProvider('extremes')]
    public function test_diverging_rejects_extreme_amounts(int $cents): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DivergingBuilder(new AmountFormatter())->build([new Balance('A', $cents, '1')], Locale::De);
    }

    #[DataProvider('extremes')]
    public function test_columns_rejects_extreme_amounts(int $cents): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->columnsBuilder()->build([1, $cents], [], Locale::De);
    }

    public function test_builders_accept_the_limit_itself(): void
    {
        $max = ChartLimits::MAX_CENTS;

        $segments = $this->splitBuilder()->byRank([new SplitPart('a', 'A', $max), new SplitPart('b', 'B', $max)], Locale::En, 'Other');
        $rows = new DivergingBuilder(new AmountFormatter())->build([new Balance('A', $max, '1'), new Balance('B', -$max, '2')], Locale::En);
        $columns = $this->columnsBuilder()->build([-$max, $max], [], Locale::En);

        self::assertSame([50.0, 50.0], array_column($segments, 'pct'));
        self::assertSame([100.0, 100.0], array_column($rows, 'pct'));
        self::assertSame([0.0, 100.0], array_column($columns['bars'], 'pct'));
    }

    private function splitBuilder(): SplitBuilder
    {
        return new SplitBuilder(new AmountFormatter(), new PercentFormatter());
    }

    private function columnsBuilder(): ColumnsBuilder
    {
        return new ColumnsBuilder(new AmountFormatter());
    }

    /**
     * @param list<array<string, mixed>> $bars
     *
     * @return array<int, mixed> bar index => value, for bars that carry the key
     */
    private function present(array $bars, string $key): array
    {
        $found = [];

        foreach ($bars as $index => $bar) {
            if (array_key_exists($key, $bar)) {
                $found[$index] = $bar[$key];
            }
        }

        return $found;
    }

    /**
     * Ints become floats so JSON ints (100) equal builder floats (100.0).
     *
     * @param array<array-key, mixed> $rows
     *
     * @return array<array-key, mixed>
     */
    private function normalize(array $rows): array
    {
        $out = [];

        foreach ($rows as $key => $row) {
            if (is_array($row)) {
                ksort($row);
                $row = $this->normalize($row);
            }

            $out[$key] = is_int($row) ? (float) $row : $row;
        }

        return $out;
    }

    /**
     * @param array<array-key, mixed> $block
     *
     * @return list<array<array-key, mixed>>
     */
    private function entries(array $block, string $key): array
    {
        $list = $block[$key] ?? null;
        self::assertIsArray($list);
        $entries = [];

        foreach ($list as $entry) {
            self::assertIsArray($entry);
            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * @throws JsonException
     *
     * @return array<array-key, mixed>
     */
    private function block(string $example, string $type): array
    {
        $decoded = json_decode((string) file_get_contents(self::EXAMPLES . '/' . $example . '.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        foreach ($this->entries($decoded, 'blocks') as $block) {
            $content = $block[$type] ?? null;

            if (is_array($content)) {
                return $content;
            }
        }

        self::fail('Example has no ' . $type . ' block.');
    }
}
