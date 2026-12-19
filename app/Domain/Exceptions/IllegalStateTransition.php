<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use App\Enums\InvoiceStatus;

final class IllegalStateTransition extends DomainException
{
    public function __construct(public readonly InvoiceStatus $from, public readonly InvoiceStatus $to)
    {
        parent::__construct("An invoice cannot move from '{$from->value}' to '{$to->value}'.");
    }

    public function type(): string
    {
        return 'illegal-state-transition';
    }

    public function title(): string
    {
        return 'Illegal invoice state transition';
    }
}
