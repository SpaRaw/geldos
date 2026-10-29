<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\SharedAccounts;

use App\Domain\SharedAccounts\PayPalMeLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PayPalMeLink::class)]
final class PayPalMeLinkTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function amounts(): iterable
    {
        yield 'whole euros' => [1_200, '12.00'];

        yield 'trailing zero kept' => [1_230, '12.30'];

        yield 'cents only' => [5, '0.05'];

        yield 'thousands without separator' => [123_456, '1234.56'];
    }

    #[DataProvider('amounts')]
    public function test_it_formats_the_amount_with_a_dot_and_two_places(int $cents, string $expected): void
    {
        self::assertSame("https://paypal.me/anna/{$expected}EUR", PayPalMeLink::url('anna', $cents));
    }
}
