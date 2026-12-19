<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Exceptions\InvoiceImmutable;
use App\Domain\Money\Money;
use App\Enums\InvoiceStatus;
use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Contracts\Auditable;
use App\Observers\AuditObserver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organisation_id
 * @property int $customer_id
 * @property string|null $number
 * @property InvoiceStatus $status
 * @property string $currency
 * @property CarbonImmutable|null $issue_date
 * @property CarbonImmutable|null $due_date
 * @property int $subtotal
 * @property int $discount_total
 * @property int $tax_total
 * @property int $total
 * @property int $amount_paid
 * @property int $amount_credited
 * @property string|null $notes
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $voided_at
 * @property-read Customer $customer
 */
#[Fillable([
    'organisation_id', 'customer_id', 'number', 'status', 'currency', 'issue_date', 'due_date',
    'subtotal', 'discount_total', 'tax_total', 'total', 'amount_paid', 'amount_credited',
    'notes', 'sent_at', 'paid_at', 'voided_at',
])]
#[ObservedBy(AuditObserver::class)]
class Invoice extends Model implements Auditable
{
    use BelongsToOrganisation, HasFactory;

    /**
     * Once issued, only these columns may still change (driven by payments, credit notes, voiding).
     * Anything else must go through a credit note.
     */
    private const array MUTABLE_AFTER_ISSUE = ['status', 'amount_paid', 'amount_credited', 'paid_at', 'voided_at', 'updated_at'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'issue_date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'sent_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'tax_total' => 'integer',
            'total' => 'integer',
            'amount_paid' => 'integer',
            'amount_credited' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Defence in depth: even code that bypasses the service layer cannot edit an issued invoice.
        static::updating(function (Invoice $invoice): void {
            $original = InvoiceStatus::from($invoice->getRawOriginal('status'));
            if ($original->isEditable()) {
                return;
            }
            $illegal = array_diff(array_keys($invoice->getDirty()), self::MUTABLE_AFTER_ISSUE);
            if ($illegal !== []) {
                throw new InvoiceImmutable($original->value);
            }
        });

        static::deleting(function (Invoice $invoice): void {
            if (! InvoiceStatus::from($invoice->getRawOriginal('status'))->isEditable()) {
                throw new InvoiceImmutable($invoice->status->value);
            }
        });
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    /** @return HasMany<CreditNote, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->orderBy('id');
    }

    /** @return HasMany<AuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'invoice_id')->orderBy('created_at')->orderBy('id');
    }

    public function money(int $minor): Money
    {
        return Money::of($minor, $this->currency);
    }

    public function totalMoney(): Money
    {
        return $this->money($this->total);
    }

    /** total - payments - credit notes */
    public function balanceDue(): Money
    {
        return $this->money($this->total - $this->amount_paid - $this->amount_credited);
    }

    public function isOverdue(?CarbonImmutable $today = null): bool
    {
        $today ??= CarbonImmutable::today();

        return $this->status->isOpen()
            && $this->due_date !== null
            && $this->due_date->lt($today);
    }

    public function daysOverdue(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();

        return $this->isOverdue($today) ? (int) $this->due_date->diffInDays($today) : 0;
    }

    /** Status shown to humans: stored status, or "overdue" when an open invoice is past due. */
    public function displayStatus(): string
    {
        return $this->isOverdue() ? 'overdue' : $this->status->value;
    }

    /** @param Builder<Invoice> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value]);
    }

    /** @param Builder<Invoice> $query */
    public function scopeOverdue(Builder $query): void
    {
        $query->open()->whereDate('due_date', '<', CarbonImmutable::today()->toDateString());
    }

    public function auditOrganisationId(): int
    {
        return $this->organisation_id;
    }

    public function auditInvoiceId(): ?int
    {
        return $this->id;
    }

    public function auditCreatedEvent(): string
    {
        return 'created';
    }
}
