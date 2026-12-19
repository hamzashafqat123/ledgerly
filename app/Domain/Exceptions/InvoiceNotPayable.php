<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

final class InvoiceNotPayable extends DomainException
{
    public function __construct(string $status, string $action = 'payments')
    {
        parent::__construct("An invoice in status '{$status}' cannot accept {$action}. Only sent or partially paid invoices can.");
    }

    public function type(): string
    {
        return 'invoice-not-open';
    }

    public function title(): string
    {
        return 'Invoice is not open';
    }
}
