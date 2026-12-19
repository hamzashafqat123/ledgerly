<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\Invoice;
use App\Services\InvoicePdfRenderer;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class InvoiceDocumentController extends Controller
{
    /**
     * Download the invoice as a PDF.
     *
     * @response 200 application/pdf
     */
    public function pdf(Invoice $invoice, InvoicePdfRenderer $renderer): Response
    {
        Gate::authorize('view', $invoice);

        return response($renderer->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$renderer->filename($invoice).'"',
        ]);
    }

    /**
     * Invoice history.
     *
     * Every change to the invoice, its lines, payments and credit notes, oldest first:
     * who, what, before/after values, when and from which IP.
     */
    public function audit(Invoice $invoice): AnonymousResourceCollection
    {
        Gate::authorize('view', $invoice);

        return AuditLogResource::collection($invoice->auditLogs()->with('user')->get());
    }
}
