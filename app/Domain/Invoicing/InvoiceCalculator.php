<?php

declare(strict_types=1);

namespace App\Domain\Invoicing;

use App\Domain\Money\Money;
use App\Domain\Money\RoundingMode;

/**
 * The single place where invoice amounts are computed.
 *
 * Order of operations for each line, rounding to a whole minor unit at every step:
 *   gross    = round(quantity x unit price)
 *   discount = round(gross x discount%)
 *   net      = gross - discount
 *   tax      = round(net x tax rate)          <- tax is calculated per line
 *   total    = net + tax
 *
 * Invoice totals are plain sums of the rounded line values, so the lines on the PDF
 * always add up exactly to the totals printed beneath them.
 */
final readonly class InvoiceCalculator
{
    public function __construct(private RoundingMode $rounding = RoundingMode::HalfUp) {}

    public function line(LineInput $line, string $currency): LineAmounts
    {
        $gross = Money::of($line->unitPrice, $currency)->times($line->quantity, $this->rounding);
        $discount = $gross->percentage($line->discountBp, $this->rounding);
        $net = $gross->minus($discount);
        $tax = $net->percentage($line->taxRateBp, $this->rounding);

        return new LineAmounts($gross, $discount, $net, $tax, $net->plus($tax));
    }

    /** @param iterable<LineInput> $lines */
    public function calculate(iterable $lines, string $currency): InvoiceTotals
    {
        $computed = [];
        $subtotal = $discount = $tax = Money::zero($currency);

        foreach ($lines as $line) {
            $amounts = $this->line($line, $currency);
            $computed[] = $amounts;
            $subtotal = $subtotal->plus($amounts->net);
            $discount = $discount->plus($amounts->discount);
            $tax = $tax->plus($amounts->tax);
        }

        return new InvoiceTotals($computed, $subtotal, $discount, $tax, $subtotal->plus($tax));
    }

    public function rounding(): RoundingMode
    {
        return $this->rounding;
    }
}
