<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\SharedAccounts;

use App\Domain\SharedAccounts\SettlementTransfer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SettlementTransfer::class)]
final class SettlementTransferTest extends TestCase
{
    public function test_exposes_payer_receiver_and_amount(): void
    {
        $transfer = new SettlementTransfer(fromUserId: 3, toUserId: 7, cents: 1250);

        self::assertSame(3, $transfer->fromUserId);
        self::assertSame(7, $transfer->toUserId);
        self::assertSame(1250, $transfer->cents);
    }

    #[DataProvider('nonPositiveAmounts')]
    public function test_rejects_non_positive_amount(int $cents): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SettlementTransfer(fromUserId: 1, toUserId: 2, cents: $cents);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function nonPositiveAmounts(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
        ];
    }
}
