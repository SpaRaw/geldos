<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Accounts;

use App\Domain\Accounts\AccountType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionEnum;

#[CoversClass(AccountType::class)]
final class AccountTypeTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function storedValues(): iterable
    {
        yield 'private' => ['private'];
    }

    #[DataProvider('storedValues')]
    public function test_stored_values_resolve_to_a_type_with_the_same_value(string $stored): void
    {
        self::assertSame($stored, AccountType::from($stored)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownValues(): iterable
    {
        yield 'investment (not yet supported)' => ['investment'];

        yield 'wrong case' => ['Private'];

        yield 'empty' => [''];
    }

    #[DataProvider('unknownValues')]
    public function test_unknown_values_do_not_resolve(string $stored): void
    {
        self::assertNull(AccountType::tryFrom($stored));
    }

    public function test_private_is_the_only_type_for_now(): void
    {
        self::assertCount(1, new ReflectionEnum(AccountType::class)->getCases());
    }
}
