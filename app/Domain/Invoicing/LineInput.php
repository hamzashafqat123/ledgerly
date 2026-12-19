<?php

declare(strict_types=1);

namespace App\Domain\Invoicing;

use App\Domain\Money\Quantity;

/**
 * One invoice line as entered: quantity, unit price (minor units), discount and tax in basis points.
 */
final readonly class LineInput
{
    public string $quantity;

    public function __construct(
        string $quantity,
        public int $unitPrice,
        public int $discountBp = 0,
        public int $taxRateBp = 0,
    ) {
        $this->quantity = Quantity::normalise($quantity);

        if ($unitPrice < 0) {
            throw new \InvalidArgumentException('Unit price cannot be negative.');
        }
        if ($discountBp < 0 || $discountBp > 10_000) {
            throw new \InvalidArgumentException('Discount must be between 0 and 100%.');
        }
        if ($taxRateBp < 0 || $taxRateBp > 10_000) {
            throw new \InvalidArgumentException('Tax rate must be between 0 and 100%.');
        }
    }
}
