<?php

declare(strict_types=1);

namespace App\Domain\Money;

/**
 * How a fractional minor unit is resolved.
 *
 * HalfUp   : 0.5 rounds away from zero (2.5 -> 3, -2.5 -> -3). The default, and what
 *            most customers expect to see on an invoice.
 * HalfEven : banker's rounding, 0.5 rounds to the nearest even digit (2.5 -> 2, 3.5 -> 4).
 *            Removes the upward bias when many values are summed.
 */
enum RoundingMode: string
{
    case HalfUp = 'half_up';
    case HalfEven = 'half_even';

    /**
     * Integer division with explicit rounding. Never touches floats.
     */
    public function divide(int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new \InvalidArgumentException('Denominator must be positive.');
        }

        $quotient = intdiv($numerator, $denominator);
        $remainder = abs($numerator % $denominator);
        $sign = $numerator < 0 ? -1 : 1;
        $twice = $remainder * 2;

        if ($twice > $denominator) {
            return $quotient + $sign;
        }

        if ($twice === $denominator) {
            return match ($this) {
                self::HalfUp => $quotient + $sign,
                self::HalfEven => $quotient % 2 === 0 ? $quotient : $quotient + $sign,
            };
        }

        return $quotient;
    }
}
