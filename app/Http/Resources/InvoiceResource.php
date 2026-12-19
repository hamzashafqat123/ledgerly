<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Invoice */
final class InvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            /** Stored lifecycle status. */
            'status' => $this->status->value,
            /** Status for display: "overdue" when an open invoice is past its due date. */
            'display_status' => $this->displayStatus(),
            'is_overdue' => $this->isOverdue(),
            'days_overdue' => $this->daysOverdue(),
            'currency' => $this->currency,
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'issue_date' => $this->issue_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'subtotal' => $this->money($this->subtotal)->jsonSerialize(),
            'discount_total' => $this->money($this->discount_total)->jsonSerialize(),
            'tax_total' => $this->money($this->tax_total)->jsonSerialize(),
            'total' => $this->totalMoney()->jsonSerialize(),
            'amount_paid' => $this->money($this->amount_paid)->jsonSerialize(),
            'amount_credited' => $this->money($this->amount_credited)->jsonSerialize(),
            'balance_due' => $this->balanceDue()->jsonSerialize(),
            'notes' => $this->notes,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'voided_at' => $this->voided_at?->toIso8601String(),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(
                fn (InvoiceLine $line) => (new InvoiceLineResource($line, $this->currency))->toArray($request)
            )->all()),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'credit_notes' => CreditNoteResource::collection($this->whenLoaded('creditNotes')),
            'links' => [
                'self' => url("/api/invoices/{$this->id}"),
                'pdf' => url("/api/invoices/{$this->id}/pdf"),
                'audit' => url("/api/invoices/{$this->id}/audit"),
            ],
        ];
    }
}
