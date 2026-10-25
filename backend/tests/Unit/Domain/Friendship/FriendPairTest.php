<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Friendship;

use App\Domain\Friendship\FriendPair;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FriendPair::class)]
final class FriendPairTest extends TestCase
{
    public function test_orders_the_ids_regardless_of_argument_order(): void
    {
        $pair = FriendPair::of(9, 4);

        self::assertSame(4, $pair->lowId);
        self::assertSame(9, $pair->highId);
        self::assertSame(4, FriendPair::of(4, 9)->lowId);
        self::assertSame(9, FriendPair::of(4, 9)->highId);
    }

    public function test_rejects_a_user_paired_with_themselves(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FriendPair::of(3, 3);
    }
}
