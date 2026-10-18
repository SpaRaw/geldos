<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use App\Domain\Shared\Exceptions\InvalidAllocationRatios;
use App\Domain\Shared\Exceptions\InvalidMoneyAmount;
use App\Domain\Shared\Exceptions\MoneyOverflow;

/**
 * Immutable EUR amount held as whole cents.
 *
 * Only integer arithmetic is used. Operations that leave the integer range throw instead of wrapping.
 */
final readonly class Money
{
    private const string DECIMAL_PATTERN = '/\A(-?)(\d+)(?:\.(\d{1,2}))?\z/';

    private function __construct(private int $cents) {}

    public static function ofCents(int $cents): self
    {
        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Parses a plain decimal string such as "12", "12.5", "12.34" or "-3.00" into cents.
     *
     * The string is split into whole and fraction digits and never converted through a binary fraction,
     * so parsing is exact. Signs other than "-", separators, exponents, whitespace and more than 2 decimals are rejected.
     *
     * @throws InvalidMoneyAmount
     */
    public static function fromDecimalString(string $amount): self
    {
        if (preg_match(self::DECIMAL_PATTERN, $amount, $parts) !== 1) {
            throw InvalidMoneyAmount::notADecimal();
        }

        $digits = mb_ltrim($parts[2] . mb_str_pad($parts[3] ?? '', 2, '0'), '0');
        $digits = $digits === '' ? '0' : $digits;
        $signed = $parts[1] === '-' && $digits !== '0' ? '-' . $digits : $digits;

        $cents = filter_var($signed, FILTER_VALIDATE_INT);

        if ($cents === false) {
            throw InvalidMoneyAmount::outOfRange();
        }

        return new self($cents);
    }

    public function cents(): int
    {
        return $this->cents;
    }

    /**
     * @throws MoneyOverflow
     */
    public function plus(self $other): self
    {
        return new self(self::add($this->cents, $other->cents));
    }

    /**
     * @throws MoneyOverflow
     */
    public function minus(self $other): self
    {
        return new self(self::subtract($this->cents, $other->cents));
    }

    /**
     * @throws MoneyOverflow
     */
    public function negate(): self
    {
        return self::zero()->minus($this);
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    /**
     * @return -1|0|1
     */
    public function compare(self $other): int
    {
        return $this->cents <=> $other->cents;
    }

    /**
     * Splits this amount proportionally to $ratios so that the parts always add up to this amount.
     *
     * Every part is first rounded toward zero. The cents left over are then handed out one at a time, in list order,
     * to the parts whose ratio is greater than zero: 1.00 EUR over [1, 1, 1] gives 0.34, 0.33, 0.33.
     * A negative amount is split as the mirror image of its positive counterpart.
     *
     * @param list<int> $ratios non-negative weights, at least one greater than zero
     *
     * @throws InvalidAllocationRatios when $ratios is empty, contains a negative value or has no positive value
     * @throws MoneyOverflow when the ratio arithmetic leaves the integer range (ratios in the billions)
     *
     * @return list<self> one part per ratio, in the order of $ratios
     */
    public function allocate(array $ratios): array
    {
        if ($ratios === []) {
            throw InvalidAllocationRatios::noRatios();
        }

        if (min($ratios) < 0) {
            throw InvalidAllocationRatios::negativeRatio();
        }

        $totalRatio = 0;

        foreach ($ratios as $ratio) {
            $totalRatio = self::add($totalRatio, $ratio);
        }

        if ($totalRatio === 0) {
            throw InvalidAllocationRatios::noPositiveRatio();
        }

        $allocated = 0;

        foreach ($ratios as $ratio) {
            $allocated = self::add($allocated, $this->roundedShare($ratio, $totalRatio));
        }

        $leftover = self::subtract($this->cents, $allocated);
        $leftoverStep = $this->cents <=> 0;
        $parts = [];

        foreach ($ratios as $ratio) {
            $extra = 0;

            if ($ratio > 0 && $leftover !== 0) {
                $extra = $leftoverStep;
                $leftover = self::subtract($leftover, $leftoverStep);
            }

            $parts[] = new self(self::add($this->roundedShare($ratio, $totalRatio), $extra));
        }

        return $parts;
    }

    /**
     * Share of this amount for $ratio, rounded toward zero, without ever forming cents * ratio.
     *
     * With cents = quotient * totalRatio + remainder, the share is quotient * ratio + remainder * ratio / totalRatio,
     * and ratio <= totalRatio keeps the first term within the amount.
     *
     * @throws MoneyOverflow
     */
    private function roundedShare(int $ratio, int $totalRatio): int
    {
        $quotient = intdiv($this->cents, $totalRatio);
        $remainder = $this->cents % $totalRatio;

        return self::add(
            self::multiply($quotient, $ratio),
            intdiv(self::multiply($remainder, $ratio), $totalRatio),
        );
    }

    /**
     * @throws MoneyOverflow
     */
    private static function add(int $left, int $right): int
    {
        $overflows = $right > 0 ? $left > PHP_INT_MAX - $right : $left < PHP_INT_MIN - $right;

        return $overflows ? throw MoneyOverflow::inOperation('addition') : $left + $right;
    }

    /**
     * @throws MoneyOverflow
     */
    private static function subtract(int $left, int $right): int
    {
        $overflows = $right > 0 ? $left < PHP_INT_MIN + $right : $left > PHP_INT_MAX + $right;

        return $overflows ? throw MoneyOverflow::inOperation('subtraction') : $left - $right;
    }

    /**
     * $factor must not be negative.
     *
     * @throws MoneyOverflow
     */
    private static function multiply(int $amount, int $factor): int
    {
        if ($factor === 0) {
            return 0;
        }

        if ($amount > intdiv(PHP_INT_MAX, $factor) || $amount < intdiv(PHP_INT_MIN, $factor)) {
            throw MoneyOverflow::inOperation('multiplication');
        }

        return $amount * $factor;
    }
}
