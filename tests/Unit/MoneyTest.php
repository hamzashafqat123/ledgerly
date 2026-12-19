<?php

namespace Tests\Unit;

use App\Domain\Exceptions\CurrencyMismatch;
use App\Domain\Money\Money;
use App\Domain\Money\Quantity;
use App\Domain\Money\RoundingMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_adds_and_subtracts_in_the_same_currency(): void
    {
        $a = Money::of(1050, 'GBP');
        $b = Money::of(275, 'gbp');

        $this->assertSame(1325, $a->plus($b)->amount);
        $this->assertSame(775, $a->minus($b)->amount);
        $this->assertSame('GBP', $b->currency);
    }

    public function test_refuses_to_mix_currencies(): void
    {
        $this->expectException(CurrencyMismatch::class);

        Money::of(100, 'GBP')->plus(Money::of(100, 'EUR'));
    }

    public function test_rejects_invalid_currency_codes(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Money::of(100, 'POUNDS');
    }

    public function test_overflow_is_refused_instead_of_becoming_a_float(): void
    {
        $this->expectException(\OverflowException::class);

        Money::of(PHP_INT_MAX, 'GBP')->plus(Money::of(1, 'GBP'));
    }

    /** @return array<string, array{int, string, string}> */
    public static function formats(): array
    {
        return [
            'pounds' => [123450, 'GBP', '£1,234.50'],
            'pence only' => [5, 'GBP', '£0.05'],
            'negative' => [-1999, 'EUR', '-€19.99'],
            'zero-decimal yen' => [1500, 'JPY', '¥1,500'],
            'unknown symbol' => [100000, 'CHF', 'CHF 1,000.00'],
        ];
    }

    #[DataProvider('formats')]
    public function test_formats_for_display(int $minor, string $currency, string $expected): void
    {
        $this->assertSame($expected, Money::of($minor, $currency)->format());
    }

    public function test_decimal_string_is_exact(): void
    {
        $this->assertSame('0.10', Money::of(10, 'GBP')->toDecimal());
        $this->assertSame('-12.03', Money::of(-1203, 'GBP')->toDecimal());
    }

    public function test_percentage_in_basis_points(): void
    {
        $this->assertSame(200, Money::of(1000, 'GBP')->percentage(2000)->amount);       // 20% of 10.00
        $this->assertSame(1, Money::of(5, 'GBP')->percentage(2000)->amount);            // 1.0p exactly
        $this->assertSame(1, Money::of(3, 'GBP')->percentage(2000)->amount);            // 0.6p -> 1p
        $this->assertSame(0, Money::of(2, 'GBP')->percentage(2000)->amount);            // 0.4p -> 0p
    }

    public function test_quantity_parsing_never_uses_floats(): void
    {
        $this->assertSame(1500, Quantity::toMilli('1.5'));
        $this->assertSame(125, Quantity::toMilli('0.125'));
        $this->assertSame(3000, Quantity::toMilli('3'));
        $this->assertSame('2.500', Quantity::normalise('2.5'));
    }

    public function test_quantity_with_more_than_three_decimals_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Quantity::toMilli('1.2345');
    }

    /** @return array<string, array{int, int, int, int}> */
    public static function roundingCases(): array
    {
        // numerator, denominator, half-up, half-even
        return [
            'exact' => [10, 5, 2, 2],
            'below half' => [14, 10, 1, 1],
            'above half' => [16, 10, 2, 2],
            '1.5' => [15, 10, 2, 2],
            '2.5' => [25, 10, 3, 2],
            '-2.5' => [-25, 10, -3, -2],
            '-1.5' => [-15, 10, -2, -2],
            '-1.4' => [-14, 10, -1, -1],
            '0.5' => [5, 10, 1, 0],
        ];
    }

    #[DataProvider('roundingCases')]
    public function test_rounding_modes(int $num, int $den, int $halfUp, int $halfEven): void
    {
        $this->assertSame($halfUp, RoundingMode::HalfUp->divide($num, $den));
        $this->assertSame($halfEven, RoundingMode::HalfEven->divide($num, $den));
    }
}
