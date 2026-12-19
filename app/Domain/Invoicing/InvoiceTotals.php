<?php

declare(strict_types=1);

namespace App\Domain\Invoicing;

use App\Domain\Money\Money;

final readonly class InvoiceTotals
{
    /** @param list<LineAmounts> $lines */
    public function __construct(
        public array $lines,
        public Money $subtotal,   // sum of net line amounts (after discount, before tax)
        public Money $discount,   // sum of line discounts (informational)
        public Money $tax,        // sum of per-line tax
        public Money $total,      // subtotal + tax
    ) {}
}
