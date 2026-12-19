<?php

namespace Tests\Feature;

use App\Domain\Exceptions\InvoiceImmutable;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvoiceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_draft_with_server_side_totals(): void
    {
        $user = $this->actingAsRole(Role::Accountant);
        $customer = Customer::factory()->create(['organisation_id' => $user->organisation_id, 'currency' => 'GBP']);
        $product = Product::factory()->create(['organisation_id' => $user->organisation_id, 'unit_price' => 65000, 'tax_rate_bp' => 2000]);

        $response = $this->postJson('/api/invoices', [
            'customer_id' => $customer->id,
            'lines' => [
                ['product_id' => $product->id, 'quantity' => '1.5'],
                ['description' => 'Copy', 'quantity' => 3, 'unit_price' => 1999, 'discount_bp' => 1000, 'tax_rate_bp' => 2000],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.number', null)
            ->assertJsonPath('data.currency', 'GBP')
            ->assertJsonPath('data.lines.0.description', $product->name)
            ->assertJsonPath('data.lines.0.net.amount', 97500)
            ->assertJsonPath('data.lines.1.net.amount', 5397)
            ->assertJsonPath('data.subtotal.amount', 97500 + 5397)
            ->assertJsonPath('data.tax_total.amount', 19500 + 1079)
            ->assertJsonPath('data.total.amount', 97500 + 5397 + 19500 + 1079)
            ->assertJsonPath('data.total.formatted', '£1,234.76');
    }

    public function test_validation_errors_are_problem_json(): void
    {
        $this->actingAsRole(Role::Owner);

        $this->postJson('/api/invoices', ['lines' => [['quantity' => '1.2345']]])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', 'urn:ledgerly:problem:validation-failed')
            ->assertJsonPath('status', 422)
            ->assertJsonValidationErrors(['customer_id', 'lines.0.quantity', 'lines.0.unit_price']);
    }

    public function test_updating_a_draft_replaces_lines_and_recalculates(): void
    {
        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->draftFor($user);
        Sanctum::actingAs($user);

        $this->patchJson("/api/invoices/{$invoice->id}", [
            'lines' => [['description' => 'Hosting', 'quantity' => '12', 'unit_price' => 9500, 'tax_rate_bp' => 2000]],
        ])->assertOk()
            ->assertJsonCount(1, 'data.lines')
            ->assertJsonPath('data.total.amount', 114000 + 22800);
    }

    public function test_sending_assigns_a_number_and_dates(): void
    {
        $this->travelTo('2026-03-10 09:00:00');
        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->draftFor($user);
        Sanctum::actingAs($user);

        $this->postJson("/api/invoices/{$invoice->id}/send")
            ->assertOk()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.number', 'INV-2026-0001')
            ->assertJsonPath('data.issue_date', '2026-03-10')
            ->assertJsonPath('data.due_date', '2026-04-09');
    }

    public function test_issued_invoices_are_immutable(): void
    {
        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);

        $this->patchJson("/api/invoices/{$invoice->id}", ['notes' => 'changed'])
            ->assertStatus(422)
            ->assertJsonPath('type', 'urn:ledgerly:problem:invoice-immutable');

        $this->deleteJson("/api/invoices/{$invoice->id}")->assertStatus(422);
    }

    public function test_immutability_is_also_enforced_on_the_model(): void
    {
        $invoice = $this->sentInvoiceFor($this->userWithRole());

        $this->expectException(InvoiceImmutable::class);
        $invoice->update(['total' => 1]);
    }

    public function test_lines_of_an_issued_invoice_cannot_be_changed_directly(): void
    {
        $invoice = $this->sentInvoiceFor($this->userWithRole());

        $this->expectException(InvoiceImmutable::class);
        $invoice->lines()->first()->update(['unit_price' => 1]);
    }

    public function test_draft_can_be_voided_but_not_sent_afterwards(): void
    {
        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->draftFor($user);
        Sanctum::actingAs($user);

        $this->postJson("/api/invoices/{$invoice->id}/void")->assertOk()->assertJsonPath('data.status', 'void');
        $this->postJson("/api/invoices/{$invoice->id}/send")
            ->assertStatus(422)
            ->assertJsonPath('type', 'urn:ledgerly:problem:illegal-state-transition');
    }

    public function test_illegal_transitions_return_422(): void
    {
        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);

        $this->postJson("/api/invoices/{$invoice->id}/void")
            ->assertStatus(422)
            ->assertJsonPath('detail', "An invoice cannot move from 'sent' to 'void'.");
        $this->postJson("/api/invoices/{$invoice->id}/send")->assertStatus(422);
    }

    public function test_overdue_is_derived_from_due_date(): void
    {
        $this->travelTo('2026-01-01 09:00:00');
        $user = $this->userWithRole(Role::Owner);
        $invoice = $this->sentInvoiceFor($user);
        Sanctum::actingAs($user);

        $this->travelTo('2026-02-15 09:00:00');

        $this->getJson("/api/invoices/{$invoice->id}")
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.display_status', 'overdue')
            ->assertJsonPath('data.days_overdue', 15);

        $this->getJson('/api/invoices?status=overdue')->assertJsonCount(1, 'data');
        $this->getJson('/api/invoices?status=draft')->assertJsonCount(0, 'data');
    }

    public function test_draft_in_one_currency_cannot_use_product_priced_in_another(): void
    {
        $user = $this->actingAsRole(Role::Owner);
        $customer = Customer::factory()->create(['organisation_id' => $user->organisation_id, 'currency' => 'EUR']);
        $product = Product::factory()->create(['organisation_id' => $user->organisation_id, 'currency' => 'GBP']);

        $this->postJson('/api/invoices', ['customer_id' => $customer->id, 'lines' => [['product_id' => $product->id, 'quantity' => '1']]])
            ->assertStatus(422)
            ->assertJsonPath('type', 'urn:ledgerly:problem:currency-mismatch');
    }
}
