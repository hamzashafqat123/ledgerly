<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\Money;
use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Contracts\Auditable;
use App\Observers\AuditObserver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organisation_id
 * @property int $invoice_id
 * @property string $number
 * @property int $amount
 * @property string $currency
 * @property string $reason
 * @property CarbonImmutable $issued_on
 */
#[Fillable(['organisation_id', 'invoice_id', 'number', 'amount', 'currency', 'reason', 'issued_on'])]
#[ObservedBy(AuditObserver::class)]
class CreditNote extends Model implements Auditable
{
    use BelongsToOrganisation;

    protected function casts(): array
    {
        return ['amount' => 'integer', 'issued_on' => 'immutable_date'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function money(): Money
    {
        return Money::of($this->amount, $this->currency);
    }

    public function auditOrganisationId(): int
    {
        return $this->organisation_id;
    }

    public function auditInvoiceId(): ?int
    {
        return $this->invoice_id;
    }

    public function auditCreatedEvent(): string
    {
        return 'credit_note_issued';
    }
}
