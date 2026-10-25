<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Ledger;

use App\Domain\Ledger\CategoryName;
use App\Domain\Ledger\Exceptions\InvalidCategoryName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CategoryName::class)]
#[CoversClass(InvalidCategoryName::class)]
final class CategoryNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function normalizations(): iterable
    {
        yield 'already normalized' => ['lebensmittel', 'lebensmittel'];

        yield 'upper case' => ['LEBENSMITTEL', 'lebensmittel'];

        yield 'mixed case' => ['Lebensmittel', 'lebensmittel'];

        yield 'umlauts are lowered' => ['ÄPFEL', 'äpfel'];

        yield 'sharp s stays' => ['Straße', 'straße'];

        yield 'surrounding and inner whitespace' => ['  Lebens   Mittel ', 'lebens mittel'];

        yield 'tabs and newlines count as whitespace' => ["Lebens\t\n Mittel", 'lebens mittel'];

        yield 'no-break space counts as whitespace' => ["\u{00A0}Lebens\u{00A0}\u{00A0}Mittel\u{00A0}", 'lebens mittel'];

        yield 'whitespace only' => ["  \t ", ''];

        yield 'empty' => ['', ''];

        yield 'accents are kept' => ['Café', 'café'];

        yield 'dotted capital i becomes one character' => ["\u{0130}stanbul", 'istanbul'];
    }

    /**
     * @throws InvalidCategoryName
     */
    #[DataProvider('normalizations')]
    public function test_normalize_trims_collapses_whitespace_and_lowers_case(string $name, string $expected): void
    {
        self::assertSame($expected, CategoryName::normalize($name));
    }

    /**
     * @throws InvalidCategoryName
     */
    public function test_normalize_is_idempotent(): void
    {
        $once = CategoryName::normalize('  ÄPFEL   und   Birnen ');

        self::assertSame($once, CategoryName::normalize($once));
    }

    /**
     * @throws InvalidCategoryName
     */
    public function test_normalize_keeps_one_character_per_character(): void
    {
        $name = str_repeat("\u{0130}", 50);

        self::assertSame(50, mb_strlen(CategoryName::normalize($name)));
    }

    /**
     * @throws InvalidCategoryName
     */
    public function test_normalize_rejects_text_that_is_not_valid_utf8(): void
    {
        $this->expectException(InvalidCategoryName::class);

        CategoryName::normalize("Leben\xC3\x28smittel");
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function displayNames(): iterable
    {
        yield 'untouched' => ['Lebensmittel', 'Lebensmittel'];

        yield 'surrounding whitespace is trimmed' => ['  Lebensmittel ', 'Lebensmittel'];

        yield 'case is kept' => ['ÄPFEL', 'ÄPFEL'];

        yield 'inner whitespace is kept' => ['Lebens   Mittel', 'Lebens   Mittel'];

        yield 'no-break spaces are trimmed' => ["\u{00A0}Lebensmittel\u{00A0}", 'Lebensmittel'];
    }

    #[DataProvider('displayNames')]
    public function test_display_trims_the_name_as_entered(string $name, string $expected): void
    {
        self::assertSame($expected, CategoryName::display($name));
    }
}
