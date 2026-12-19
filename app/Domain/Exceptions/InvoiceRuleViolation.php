<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

/** A general invoice business rule, e.g. "cannot send an invoice with no lines". */
final class InvoiceRuleViolation extends DomainException
{
    public function type(): string
    {
        return 'invoice-rule-violation';
    }

    public function title(): string
    {
        return 'Invoice rule violation';
    }
}
