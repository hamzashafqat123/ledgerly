<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Exceptions\InvoiceImmutable;
use App\Models\Contracts\Auditable;
use App\Observers\AuditObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lines have no organisation_id of their own; they are only ever reached through
 * their (tenant-scoped) invoice.
 *
 * @property int $id
 * @property int $invoice_id
 * @property int|null $product_id
 * @property int $position
 * @property string $description
 * @property string $quantity
 * @property int $unit_price
 * @property int $discount_bp
 * @property int $tax_rate_bp
 * @property int $gross_amount
 * @property int $discount_amount
 * @property int $net_amount
 * @property int $tax_amount
 * @property int $total_amount
 * @property-read Invoice $invoice
 */
#[Fillable([
    'invoice_id', 'product_id', 'position', 'description', 'quantity', 'unit_price', 'discount_bp',
    'tax_rate_bp', 'gross_amount', 'discount_amount', 'net_amount', 'tax_amount', 'total_amount',
])]
#[ObservedBy(AuditObserver::class)]
class InvoiceLine extends Model implements Auditable
{
    protected function casts(): array
    {
        return [
            'unit_price' => 'integer', 'discount_bp' => 'integer', 'tax_rate_bp' => 'integer',
            'gross_amount' => 'integer', 'discount_amount' => 'integer', 'net_amount' => 'integer',
            'tax_amount' => 'integer', 'total_amount' => 'integer', 'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        $guard = function (InvoiceLine $line): void {
            $invoice = $line->invoice()->withoutGlobalScopes()->first();
            if ($invoice !== null && ! $invoice->status->isEditable()) {
                throw new InvoiceImmutable($invoice->status->value);
            }
        };

        static::saving($guard);
        static::deleting($guard);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function auditOrganisationId(): int
    {
        return (int) $this->invoice()->withoutGlobalScopes()->value('organisation_id');
    }

    public function auditInvoiceId(): ?int
    {
        return $this->invoice_id;
    }

    public function auditCreatedEvent(): string
    {
        return 'line_added';
    }
}
