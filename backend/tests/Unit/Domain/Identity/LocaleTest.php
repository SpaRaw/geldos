<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Identity;

use App\Domain\Identity\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Locale::class)]
final class LocaleTest extends TestCase
{
    /**
     * @return iterable<string, array{string, Locale}>
     */
    public static function supportedCodes(): iterable
    {
        yield 'german' => ['de', Locale::De];

        yield 'english' => ['en', Locale::En];
    }

    #[DataProvider('supportedCodes')]
    public function test_resolves_supported_codes(string $code, Locale $expected): void
    {
        self::assertSame($expected, Locale::tryFrom($code));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupportedCodes(): iterable
    {
        yield 'french' => ['fr'];

        yield 'upper case' => ['DE'];

        yield 'regional' => ['en-US'];

        yield 'empty' => [''];
    }

    #[DataProvider('unsupportedCodes')]
    public function test_rejects_unsupported_codes(string $code): void
    {
        self::assertNull(Locale::tryFrom($code));
    }

    /**
     * @return iterable<string, array{Locale}>
     */
    public static function germanOnly(): iterable
    {
        yield 'german' => [Locale::De];
    }

    #[DataProvider('germanOnly')]
    public function test_german_is_the_default(Locale $german): void
    {
        self::assertSame($german, Locale::DEFAULT);
    }
}
