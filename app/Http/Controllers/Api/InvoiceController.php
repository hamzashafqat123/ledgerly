<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\InvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $invoices) {}

    /**
     * List invoices.
     *
     * Filter with `status` (draft, sent, partially_paid, paid, void, or the derived `overdue`)
     * and `customer_id`. Newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'sent', 'partially_paid', 'paid', 'void', 'overdue', 'open'])],
            'customer_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = Invoice::query()->with('customer')->latest('id');

        match ($status = $request->query('status')) {
            null => null,
            'overdue' => $query->overdue(),
            'open' => $query->open(),
            default => $query->where('status', $status),
        };
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->integer('customer_id'));
        }

        return InvoiceResource::collection($query->paginate($request->integer('per_page', 25)));
    }

    /** Create a draft invoice with its lines. Totals are calculated server-side. */
    public function store(InvoiceRequest $request): InvoiceResource
    {
        return new InvoiceResource($this->invoices->createDraft($request->payload()));
    }

    /** Show an invoice with lines, payments and credit notes. */
    public function show(Invoice $invoice): InvoiceResource
    {
        Gate::authorize('view', $invoice);

        return new InvoiceResource($invoice->load('customer', 'lines', 'payments', 'creditNotes'));
    }

    /** Update a draft. Issued invoices are immutable and return 422; use a credit note instead. */
    public function update(InvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        return new InvoiceResource($this->invoices->updateDraft($invoice, $request->payload()));
    }

    /** Delete a draft (owner only). */
    public function destroy(Invoice $invoice): Response
    {
        Gate::authorize('delete', $invoice);
        $this->invoices->deleteDraft($invoice);

        return response()->noContent();
    }

    /** Send (issue) a draft: assigns the next number, e.g. INV-2026-0001, and locks the invoice. */
    public function send(Invoice $invoice): InvoiceResource
    {
        Gate::authorize('transact', $invoice);

        return new InvoiceResource($this->invoices->send($invoice)->load('customer', 'lines'));
    }

    /** Void a draft. Only drafts can be voided; illegal transitions return 422. */
    public function void(Invoice $invoice): InvoiceResource
    {
        Gate::authorize('transact', $invoice);

        return new InvoiceResource($this->invoices->void($invoice)->load('customer'));
    }
}
