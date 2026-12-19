<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;

final class InvoicePdfRenderer
{
    /** @return string raw PDF bytes */
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing('customer', 'lines', 'payments', 'creditNotes', 'organisation');

        return Pdf::loadView('pdf.invoice', ['invoice' => $invoice])
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true, 'defaultFont' => 'DejaVu Sans'])
            ->output();
    }

    public function filename(Invoice $invoice): string
    {
        return ($invoice->number ?? 'DRAFT-'.$invoice->id).'.pdf';
    }
}
