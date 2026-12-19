<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Money\Money;
use App\Models\InvoiceLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lines carry no currency of their own; the invoice passes its currency in.
 *
 * @mixin InvoiceLine
 */
final class InvoiceLineResource extends JsonResource
{
    public function __construct(InvoiceLine $resource, private readonly string $currencyCode = 'GBP')
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $m = fn (int $minor) => Money::of($minor, $this->currencyCode)->jsonSerialize();

        return [
            'id' => $this->id,
            'position' => $this->position,
            'product_id' => $this->product_id,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_price' => $m($this->unit_price),
            'discount_bp' => $this->discount_bp,
            'tax_rate_bp' => $this->tax_rate_bp,
            'gross' => $m($this->gross_amount),
            'discount' => $m($this->discount_amount),
            'net' => $m($this->net_amount),
            'tax' => $m($this->tax_amount),
            'total' => $m($this->total_amount),
        ];
    }
}
