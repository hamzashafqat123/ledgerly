<?php

declare(strict_types=1);

namespace App\Models\Contracts;

use App\Observers\AuditObserver;

/**
 * Models whose changes are written to the audit log by {@see AuditObserver}.
 */
interface Auditable
{
    public function auditOrganisationId(): int;

    /** The invoice this change belongs to, so it appears in that invoice's history. */
    public function auditInvoiceId(): ?int;

    /** Event name used when the model is first created, e.g. "payment_recorded". */
    public function auditCreatedEvent(): string;
}
