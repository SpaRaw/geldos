<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\InvalidCategoryName;

/**
 * TRA-04: categories are matched case-insensitively, so every name has a normalized form that serves as its key.
 */
final readonly class CategoryName
{
    /**
     * Trims, collapses inner whitespace to single spaces and lowers the case.
     *
     * Simple case mapping keeps one character per character, so a name within CategoryLimits::NAME_MAX_LENGTH
     * never grows beyond it. Full mapping (mb_strtolower) would turn "İ" into two characters.
     *
     * @throws InvalidCategoryName
     */
    public static function normalize(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', $name) ?? throw InvalidCategoryName::notValidText();

        return mb_convert_case(mb_trim($collapsed), MB_CASE_LOWER_SIMPLE);
    }

    /**
     * The name as shown to users: exactly as entered, without surrounding whitespace.
     */
    public static function display(string $name): string
    {
        return mb_trim($name);
    }
}
