<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\Money;
use App\Models\Concerns\BelongsToOrganisation;
use App\Models\Contracts\Auditable;
use App\Observers\AuditObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A product or service that can be put on an invoice line.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $name
 * @property string|null $description
 * @property int $unit_price
 * @property string $currency
 * @property int $tax_rate_bp
 */
#[Fillable(['organisation_id', 'name', 'description', 'unit_price', 'currency', 'tax_rate_bp'])]
#[ObservedBy(AuditObserver::class)]
class Product extends Model implements Auditable
{
    use BelongsToOrganisation, HasFactory;

    protected function casts(): array
    {
        return ['unit_price' => 'integer', 'tax_rate_bp' => 'integer'];
    }

    public function price(): Money
    {
        return Money::of($this->unit_price, $this->currency);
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
