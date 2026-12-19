<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\InvoicePaid;
use App\Models\Invoice;
use App\Models\Organisation;
use App\Support\WebhookSigner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Http;

/**
 * Queued: POSTs a signed "invoice.paid" event to the organisation's webhook URL, if it has one.
 * Retries with backoff on failure (non-2xx responses throw).
 */
final class SendInvoicePaidWebhook implements ShouldQueue
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 1800];

    public function __construct(private readonly WebhookSigner $signer) {}

    public function handle(InvoicePaid $event): void
    {
        $organisation = Organisation::query()->find($event->organisationId);
        if ($organisation?->webhook_url === null || $organisation->webhook_secret === null) {
            return;
        }

        /** @var Invoice $invoice */
        $invoice = Invoice::query()->withoutGlobalScopes()->with('customer')->findOrFail($event->invoiceId);

        $body = json_encode([
            'type' => 'invoice.paid',
            'created' => now()->toIso8601String(),
            'data' => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'customer' => $invoice->customer->name,
                'total' => $invoice->totalMoney(),
                'paid_at' => $invoice->paid_at?->toIso8601String(),
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        Http::withBody($body, 'application/json')
            ->withHeaders([WebhookSigner::HEADER => $this->signer->sign($body, $organisation->webhook_secret, time())])
            ->timeout(10)
            ->post($organisation->webhook_url)
            ->throw();
    }
}
