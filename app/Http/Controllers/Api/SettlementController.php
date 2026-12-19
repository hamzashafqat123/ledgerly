<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\IssueCreditNoteRequest;
use App\Http\Requests\RecordPaymentRequest;
use App\Http\Resources\CreditNoteResource;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Services\SettlementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class SettlementController extends Controller
{
    public function __construct(private readonly SettlementService $settlement) {}

    /** List payments on an invoice. */
    public function payments(Invoice $invoice): AnonymousResourceCollection
    {
        Gate::authorize('view', $invoice);

        return PaymentResource::collection($invoice->payments()->get());
    }

    /**
     * Record a (partial) payment.
     *
     * Moves the invoice to partially_paid, or paid when the balance reaches zero.
     * Overpayment and currency mismatch return 422.
     */
    public function recordPayment(RecordPaymentRequest $request, Invoice $invoice): JsonResponse
    {
        $payment = $this->settlement->recordPayment(
            $invoice,
            Money::of($request->integer('amount'), $request->input('currency') ?? $invoice->currency),
            $request->filled('paid_on') ? CarbonImmutable::parse($request->string('paid_on')->toString()) : CarbonImmutable::today(),
            $request->input('method') ?? 'bank_transfer',
            $request->input('reference'),
        );

        return response()->json([
            'data' => (new PaymentResource($payment))->resolve($request),
            'invoice' => (new InvoiceResource($invoice->load('customer')))->resolve($request),
        ], 201);
    }

    /**
     * Issue a credit note.
     *
     * The only way to reduce what an issued invoice asks for. Reduces the balance due.
     */
    public function issueCreditNote(IssueCreditNoteRequest $request, Invoice $invoice): JsonResponse
    {
        $credit = $this->settlement->issueCreditNote(
            $invoice,
            Money::of($request->integer('amount'), $request->input('currency') ?? $invoice->currency),
            $request->string('reason')->toString(),
            $request->filled('issued_on') ? CarbonImmutable::parse($request->string('issued_on')->toString()) : null,
        );

        return response()->json([
            'data' => (new CreditNoteResource($credit))->resolve($request),
            'invoice' => (new InvoiceResource($invoice->load('customer')))->resolve($request),
        ], 201);
    }
}
