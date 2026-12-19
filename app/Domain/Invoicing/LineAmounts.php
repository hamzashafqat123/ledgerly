<?php

declare(strict_types=1);

namespace App\Domain\Invoicing;

use App\Domain\Money\Money;

final readonly class LineAmounts
{
    public function __construct(
        public Money $gross,     // quantity x unit price
        public Money $discount,  // gross x discount %
        public Money $net,       // gross - discount
        public Money $tax,       // net x tax rate
        public Money $total,     // net + tax
    ) {}
}
