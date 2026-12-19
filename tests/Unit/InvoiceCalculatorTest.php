<?php

namespace Tests\Unit;

use App\Domain\Exceptions\CurrencyMismatch;
use App\Domain\Invoicing\InvoiceCalculator;
use App\Domain\Invoicing\LineInput;
use App\Domain\Money\RoundingMode;
use PHPUnit\Framework\TestCase;

class InvoiceCalculatorTest extends TestCase
{
    private InvoiceCalculator $calc;

    protected function setUp(): void
    {
        $this->calc = new InvoiceCalculator(RoundingMode::HalfUp);
    }

    public function test_simple_line_with_tax(): void
    {
        $line = $this->calc->line(new LineInput('2', 50000, 0, 2000), 'GBP');

        $this->assertSame(100000, $line->gross->amount);
        $this->assertSame(0, $line->discount->amount);
        $this->assertSame(100000, $line->net->amount);
        $this->assertSame(20000, $line->tax->amount);
        $this->assertSame(120000, $line->total->amount);
    }

    public function test_discount_is_applied_before_tax(): void
    {
        // 3 x 19.99 = 59.97; 10% off = 5.997 -> 6.00; net 53.97; 20% tax = 10.794 -> 10.79
        $line = $this->calc->line(new LineInput('3', 1999, 1000, 2000), 'GBP');

        $this->assertSame(5997, $line->gross->amount);
        $this->assertSame(600, $line->discount->amount);
        $this->assertSame(5397, $line->net->amount);
        $this->assertSame(1079, $line->tax->amount);
        $this->assertSame(6476, $line->total->amount);
    }

    public function test_fractional_quantity_rounds_half_up(): void
    {
        // 0.5 x 0.05 = 0.025 -> 0.03 (half-up)
        $line = $this->calc->line(new LineInput('0.5', 5, 0, 0), 'GBP');

        $this->assertSame(3, $line->gross->amount);
    }

    public function test_half_even_rounding_can_be_selected(): void
    {
        $bankers = new InvoiceCalculator(RoundingMode::HalfEven);

        // 0.5 x 0.05 = 0.025 -> 0.02 (round half to even)
        $this->assertSame(2, $bankers->line(new LineInput('0.5', 5, 0, 0), 'GBP')->gross->amount);
        // 0.20% tax on 12.50 = 2.5p -> 2p under half-even, 3p under half-up
        $this->assertSame(2, $bankers->line(new LineInput('1', 1250, 0, 20), 'GBP')->tax->amount);
        $this->assertSame(3, $this->calc->line(new LineInput('1', 1250, 0, 20), 'GBP')->tax->amount);
    }

    public function test_tax_is_per_line_not_on_the_total(): void
    {
        // Three lines of 0.03 at 20% VAT: per-line tax = 0.006 -> 0.01 each = 0.03.
        // Taxing the 0.09 total once would give 0.018 -> 0.02. Per-line is the documented rule.
        $totals = $this->calc->calculate([
            new LineInput('1', 3, 0, 2000),
            new LineInput('1', 3, 0, 2000),
            new LineInput('1', 3, 0, 2000),
        ], 'GBP');

        $this->assertSame(9, $totals->subtotal->amount);
        $this->assertSame(3, $totals->tax->amount);
        $this->assertSame(12, $totals->total->amount);
    }

    public function test_totals_are_the_sum_of_rounded_lines(): void
    {
        $totals = $this->calc->calculate([
            new LineInput('1.5', 65000, 0, 2000),   // 975.00 + 195.00
            new LineInput('3', 18000, 1000, 2000),  // 540.00 - 54.00 = 486.00 + 97.20
            new LineInput('1', 55000, 0, 0),        // 550.00 zero-rated
        ], 'GBP');

        $this->assertCount(3, $totals->lines);
        $this->assertSame(97500 + 48600 + 55000, $totals->subtotal->amount);
        $this->assertSame(5400, $totals->discount->amount);
        $this->assertSame(19500 + 9720, $totals->tax->amount);
        $this->assertSame($totals->subtotal->amount + $totals->tax->amount, $totals->total->amount);

        $sumOfLineTotals = array_sum(array_map(fn ($l) => $l->total->amount, $totals->lines));
        $this->assertSame($sumOfLineTotals, $totals->total->amount);
    }

    public function test_full_discount_and_zero_price_lines(): void
    {
        $totals = $this->calc->calculate([
            new LineInput('1', 10000, 10000, 2000),  // 100% discount
            new LineInput('5', 0, 0, 2000),          // free item
        ], 'GBP');

        $this->assertSame(0, $totals->total->amount);
        $this->assertSame(10000, $totals->discount->amount);
    }

    public function test_no_lines_gives_zero_totals_in_currency(): void
    {
        $totals = $this->calc->calculate([], 'EUR');

        $this->assertSame(0, $totals->total->amount);
        $this->assertSame('EUR', $totals->total->currency);
    }

    public function test_large_amounts_stay_exact(): void
    {
        // 999,999.999 units at 9,999,999.99 would overflow floats' exact range; integers are exact.
        $line = $this->calc->line(new LineInput('1000', 999999999, 0, 2000), 'GBP');

        $this->assertSame(999999999000, $line->net->amount);
        $this->assertSame(199999999800, $line->tax->amount);
    }

    public function test_invalid_inputs_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LineInput('1', 100, 10001, 0);
    }

    public function test_negative_price_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LineInput('1', -1, 0, 0);
    }

    public function test_currency_cannot_be_mixed_inside_money_maths(): void
    {
        $line = $this->calc->line(new LineInput('1', 100, 0, 0), 'GBP');

        $this->expectException(CurrencyMismatch::class);
        $line->total->plus($this->calc->line(new LineInput('1', 100, 0, 0), 'USD')->total);
    }
}
