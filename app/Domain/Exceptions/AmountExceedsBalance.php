<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use App\Domain\Money\Money;

final class AmountExceedsBalance extends DomainException
{
    public function __construct(Money $amount, Money $balance)
    {
        parent::__construct("Amount {$amount->format()} is more than the balance due of {$balance->format()}.");
    }

    public function type(): string
    {
        return 'amount-exceeds-balance';
    }

    public function title(): string
    {
        return 'Amount exceeds balance due';
    }
}
