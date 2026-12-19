<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired once an invoice is fully settled. Dispatched only after the surrounding
 * transaction commits, so listeners never see a payment that was rolled back.
 */
final class InvoicePaid implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $invoiceId,
        public readonly int $organisationId,
    ) {}
}
