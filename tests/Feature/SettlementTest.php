<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Events\InvoicePaid;
use App\Listeners\SendInvoicePaidWebhook;
use App\Support\WebhookSigner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SettlementTest extends TestCase
{
    use RefreshDatabase;

    // The default test invoice: 2 x 500.00 + 20% VAT = 1,200.00
    private const int TOTAL = 120000;

    public function test_partial_payments_move_status_to_partially_paid_then_paid(): void
    {
        Event::fake([InvoicePaid::class]);
        $user = $this->userWithRole(Role::Accountant);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);

        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => 50000, 'reference' => 'BACS-1'])
            ->assertCreated()
            ->assertJsonPath('data.amount.amount', 50000)
            ->assertJsonPath('invoice.status', 'partially_paid')
            ->assertJsonPath('invoice.balance_due.amount', 70000);

        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => 20000])
            ->assertJsonPath('invoice.status', 'partially_paid');
        Event::assertNotDispatched(InvoicePaid::class);

        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => 50000])
            ->assertCreated()
            ->assertJsonPath('invoice.status', 'paid')
            ->assertJsonPath('invoice.balance_due.amount', 0);

        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->getJson("/api/invoices/{$invoice->id}/payments")->assertJsonCount(3, 'data');
        Event::assertDispatchedTimes(InvoicePaid::class, 1);
    }

    public function test_overpayment_is_rejected(): void
    {
        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);

        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => self::TOTAL + 1])
            ->assertStatus(422)
            ->assertJsonPath('type', 'urn:ledgerly:problem:amount-exceeds-balance')
            ->assertJsonPath('detail', 'Amount £1,200.01 is more than the balance due of £1,200.00.');

        $this->assertSame(0, $invoice->fresh()->amount_paid);
    }

    public function test_payment_currency_must_match_invoice(): void
    {
        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);

        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => 100, 'currency' => 'USD'])
            ->assertStatus(422)
            ->assertJsonPath('type', 'urn:ledgerly:problem:currency-mismatch');
    }

    public function test_drafts_and_paid_invoices_cannot_take_payments(): void
    {
        $user = $this->userWithRole(Role::Owner);
        $draft = $this->draftFor($user);
        $paid = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);
        $this->postJson("/api/invoices/{$paid->id}/payments", ['amount' => self::TOTAL])->assertCreated();

        $this->postJson("/api/invoices/{$draft->id}/payments", ['amount' => 100])
            ->assertStatus(422)->assertJsonPath('type', 'urn:ledgerly:problem:invoice-not-open');
        $this->postJson("/api/invoices/{$paid->id}/payments", ['amount' => 1])->assertStatus(422);
    }

    public function test_credit_note_reduces_balance_and_can_settle_with_payment(): void
    {
        $this->travelTo('2026-06-01 10:00:00');
        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);

        $this->postJson("/api/invoices/{$invoice->id}/credit-notes", ['amount' => 20000, 'reason' => 'Late delivery'])
            ->assertCreated()
            ->assertJsonPath('data.number', 'CN-2026-0001')
            ->assertJsonPath('invoice.status', 'partially_paid')
            ->assertJsonPath('invoice.amount_credited.amount', 20000)
            ->assertJsonPath('invoice.balance_due.amount', 100000)
            // The invoice itself is unchanged: credit notes are how issued invoices are corrected.
            ->assertJsonPath('invoice.total.amount', self::TOTAL);

        $this->postJson("/api/invoices/{$invoice->id}/credit-notes", ['amount' => 100001, 'reason' => 'too much'])
            ->assertStatus(422);

        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => 100000])
            ->assertJsonPath('invoice.status', 'paid');
    }

    public function test_paid_webhook_is_signed_and_sent(): void
    {
        Http::fake(['https://hooks.example.test/*' => Http::response('', 200)]);
        $user = $this->userWithRole(Role::Owner);
        $user->organisation->update(['webhook_url' => 'https://hooks.example.test/ledgerly', 'webhook_secret' => 'whsec_test']);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);

        // QUEUE_CONNECTION=sync in tests, so the queued listener runs immediately.
        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => self::TOTAL])->assertCreated();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($invoice) {
            $payload = json_decode($request->body(), true);

            return $request->url() === 'https://hooks.example.test/ledgerly'
                && $payload['type'] === 'invoice.paid'
                && $payload['data']['number'] === $invoice->number
                && $payload['data']['total']['amount'] === self::TOTAL
                && (new WebhookSigner)->verify($request->body(), $request->header(WebhookSigner::HEADER)[0], 'whsec_test');
        });
    }

    public function test_listener_is_queued_and_skips_orgs_without_a_webhook(): void
    {
        Http::fake();
        $this->assertTrue(is_subclass_of(SendInvoicePaidWebhook::class, ShouldQueue::class));

        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);
        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => self::TOTAL])->assertCreated();

        Http::assertNothingSent();
    }
}
