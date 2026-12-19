<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

final class CurrencyMismatch extends DomainException
{
    public function __construct(public readonly string $expected, public readonly string $actual)
    {
        parent::__construct("Currency mismatch: expected {$expected}, got {$actual}. Amounts in different currencies are never mixed.");
    }

    public function type(): string
    {
        return 'currency-mismatch';
    }

    public function title(): string
    {
        return 'Currency mismatch';
    }
}
