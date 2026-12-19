<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

final class InvoiceImmutable extends DomainException
{
    public function __construct(string $status)
    {
        parent::__construct("This invoice is '{$status}' and can no longer be edited. Issue a credit note instead.");
    }

    public function type(): string
    {
        return 'invoice-immutable';
    }

    public function title(): string
    {
        return 'Invoice is immutable';
    }
}
