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
 * @property int $amount
 * @property string $currency
 * @property CarbonImmutable $paid_on
 * @property string $method
 * @property string|null $reference
 */
#[Fillable(['organisation_id', 'invoice_id', 'amount', 'currency', 'paid_on', 'method', 'reference'])]
#[ObservedBy(AuditObserver::class)]
class Payment extends Model implements Auditable
{
    use BelongsToOrganisation;

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_on' => 'immutable_date'];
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
        return 'payment_recorded';
    }
}
