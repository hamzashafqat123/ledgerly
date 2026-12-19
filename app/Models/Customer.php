<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Contracts\Auditable;
use App\Observers\AuditObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organisation_id
 * @property string $name
 * @property string|null $email
 * @property string|null $address
 * @property string $currency
 */
#[Fillable(['organisation_id', 'name', 'email', 'address', 'currency'])]
#[ObservedBy(AuditObserver::class)]
class Customer extends Model implements Auditable
{
    use BelongsToOrganisation, HasFactory;

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function auditOrganisationId(): int
    {
        return $this->organisation_id;
    }

    public function auditInvoiceId(): ?int
    {
        return null;
    }

    public function auditCreatedEvent(): string
    {
        return 'created';
    }
}
