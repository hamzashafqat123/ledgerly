<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\CreditNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CreditNote */
final class CreditNoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->invoice_id,
            'number' => $this->number,
            'amount' => $this->money()->jsonSerialize(),
            'reason' => $this->reason,
            'issued_on' => $this->issued_on->toDateString(),
        ];
    }
}
