<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_cannot_see_another_organisations_invoice(): void
    {
        $bob = $this->userWithRole(Role::Owner);       // organisation B
        $foreign = $this->sentInvoiceFor($bob);
        $alice = $this->userWithRole(Role::Owner);     // organisation A
        Sanctum::actingAs($alice);

        foreach (['', '/pdf', '/audit', '/payments'] as $suffix) {
            $this->getJson("/api/invoices/{$foreign->id}{$suffix}")
                ->assertNotFound()
                ->assertHeader('Content-Type', 'application/problem+json');
        }

        $this->postJson("/api/invoices/{$foreign->id}/payments", ['amount' => 100])->assertNotFound();
        $this->postJson("/api/invoices/{$foreign->id}/send")->assertNotFound();
        $this->patchJson("/api/invoices/{$foreign->id}", ['notes' => 'x'])->assertNotFound();
    }

    public function test_lists_only_contain_own_records(): void
    {
        $bob = $this->userWithRole();
        $this->sentInvoiceFor($bob);
        $alice = $this->userWithRole();
        $mine = $this->draftFor($alice);
        Sanctum::actingAs($alice);

        $this->getJson('/api/invoices')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson('/api/customers')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/reports/summary')->assertJsonPath('data.0.draft_count', 1)->assertJsonPath('data.0.outstanding', 0);
    }

    public function test_cannot_invoice_another_organisations_customer(): void
    {
        $bob = $this->userWithRole();
        $theirCustomer = Customer::factory()->create(['organisation_id' => $bob->organisation_id]);
        $this->actingAsRole(Role::Owner);

        $this->postJson('/api/invoices', [
            'customer_id' => $theirCustomer->id,
            'lines' => [['description' => 'x', 'quantity' => '1', 'unit_price' => 100]],
        ])->assertStatus(422)->assertJsonValidationErrors(['customer_id']);
    }

    public function test_new_records_are_stamped_with_the_users_organisation(): void
    {
        $user = $this->actingAsRole(Role::Owner);

        $id = $this->postJson('/api/customers', ['name' => 'Acme', 'currency' => 'gbp', 'organisation_id' => 999])
            ->assertCreated()
            ->assertJsonPath('data.currency', 'GBP')
            ->json('data.id');

        $this->assertSame($user->organisation_id, Customer::query()->withoutGlobalScopes()->find($id)->organisation_id);
    }

    public function test_scope_is_not_applied_without_a_user(): void
    {
        $this->sentInvoiceFor($this->userWithRole());
        $this->sentInvoiceFor($this->userWithRole());
        auth()->forgetGuards();

        // Console/queue context sees everything and must scope explicitly.
        $this->assertSame(2, Invoice::query()->count());
    }
}
