<?php

declare(strict_types=1);

namespace App\Domain\Money;

/**
 * Quantities are decimal strings with up to three places ("2", "1.5", "0.125").
 * Internally they are handled as integer thousandths so no float ever enters the maths.
 */
final class Quantity
{
    public const string PATTERN = '/^\d{1,9}(\.\d{1,3})?$/';

    public static function toMilli(string $quantity): int
    {
        if (preg_match(self::PATTERN, $quantity) !== 1) {
            throw new \InvalidArgumentException("Invalid quantity [{$quantity}]: use up to 3 decimal places.");
        }

        [$whole, $fraction] = array_pad(explode('.', $quantity), 2, '');

        return ((int) $whole) * 1000 + (int) str_pad($fraction, 3, '0');
    }

    public static function normalise(string $quantity): string
    {
        $milli = self::toMilli($quantity);

        return sprintf('%d.%03d', intdiv($milli, 1000), $milli % 1000);
    }
}
