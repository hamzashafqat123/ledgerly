<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewer_can_read_but_not_write(): void
    {
        $org = Organisation::factory()->create();
        $owner = $this->userWithRole(Role::Owner, $org);
        $invoice = $this->sentInvoiceFor($owner);
        $customer = $invoice->customer;
        Sanctum::actingAs($this->userWithRole(Role::Viewer, $org));

        $this->getJson('/api/invoices')->assertOk();
        $this->getJson("/api/invoices/{$invoice->id}")->assertOk();
        $this->getJson("/api/invoices/{$invoice->id}/audit")->assertOk();
        $this->getJson('/api/reports/aged-receivables')->assertOk();

        $this->postJson('/api/invoices', [
            'customer_id' => $customer->id,
            'lines' => [['description' => 'x', 'quantity' => '1', 'unit_price' => 100]],
        ])->assertForbidden()->assertJsonPath('type', 'urn:ledgerly:problem:forbidden');
        $this->postJson("/api/invoices/{$invoice->id}/payments", ['amount' => 100])->assertForbidden();
        $this->postJson("/api/invoices/{$invoice->id}/credit-notes", ['amount' => 100, 'reason' => 'x'])->assertForbidden();
        $this->postJson('/api/customers', ['name' => 'x', 'currency' => 'GBP'])->assertForbidden();
        $this->deleteJson("/api/customers/{$customer->id}")->assertForbidden();
    }

    public function test_accountant_can_bill_but_not_delete(): void
    {
        $org = Organisation::factory()->create();
        $accountant = $this->userWithRole(Role::Accountant, $org);
        $draft = $this->draftFor($accountant);
        Sanctum::actingAs($accountant);

        $this->postJson('/api/customers', ['name' => 'New Co', 'currency' => 'GBP'])->assertCreated();
        $this->deleteJson("/api/invoices/{$draft->id}")->assertForbidden();
        $this->postJson("/api/invoices/{$draft->id}/send")->assertOk();
        $this->postJson("/api/invoices/{$draft->id}/payments", ['amount' => 100])->assertCreated();
    }

    public function test_owner_can_delete_a_draft_and_an_unused_customer(): void
    {
        $owner = $this->userWithRole(Role::Owner);
        $draft = $this->draftFor($owner);
        $unused = Customer::factory()->create(['organisation_id' => $owner->organisation_id]);
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/invoices/{$draft->id}")->assertNoContent();
        $this->deleteJson("/api/customers/{$unused->id}")->assertNoContent();
        $this->deleteJson("/api/customers/{$draft->customer_id}")->assertNoContent(); // its only invoice is gone
    }

    public function test_owner_cannot_delete_a_customer_with_invoices(): void
    {
        $owner = $this->userWithRole(Role::Owner);
        $invoice = $this->sentInvoiceFor($owner);
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/customers/{$invoice->customer_id}")->assertStatus(422);
    }
}
